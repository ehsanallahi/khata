<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Journal\PostJournalEntry;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\Allocator;
use App\Documents\DocumentNumbers;
use App\Documents\ExchangeRates;
use App\Documents\SystemAccounts;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidBankAccount;
use App\Exceptions\InvalidBankAmount;
use App\Exceptions\PartyArchived;
use App\Models\BankAccount;
use App\Models\Bill;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Vendor;
use App\Support\Actor;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\ExchangeRate;
use RaviStack\Ledger\Money\Money;

/**
 * FR-5.1, FR-5.2: record a payment and allocate it across open documents.
 *
 * Received: Dr bank / Cr receivable. Made: Dr payable / Cr bank. The whole
 * amount goes to the control account; allocations then say which documents
 * it settles, and any remainder is the party's credit there. The payment's
 * amount is in the party's currency.
 *
 * Cross-currency (FR-5.3). When the bank account is in another currency, the
 * caller also gives bank_amount, what actually moved through the bank. Each
 * side is converted to base at its own currency's rate on the payment date,
 * and the base difference between them is realised FX, posted on the same
 * entry. The allocator later realises the rest (payment-date rate against
 * the document's rate) exactly as for a same-currency payment.
 *
 * Documents are locked in id order before allocating, so two payments
 * against overlapping invoices cannot deadlock or over-allocate.
 */
final readonly class RecordPayment
{
    public function __construct(
        private PostJournalEntry $post,
        private Allocator $allocator,
        private DocumentNumbers $numbers,
        private ExchangeRates $rates,
        private SystemAccounts $systemAccounts,
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{direction: string, party_id: int, payment_date: string, bank_account_id: int, amount: int, fx_rate?: string|null, bank_amount?: int|null, bank_fx_rate?: string|null, method: string, reference?: string|null, notes?: string|null, allocations?: list<array{document_id: int, amount: int}>}  $data
     */
    public function execute(array $data): Payment
    {
        return DB::transaction(function () use ($data): Payment {
            $direction = PaymentDirection::from($data['direction']);
            $received = $direction === PaymentDirection::Received;
            $party = $received ? Customer::query()->findOrFail($data['party_id']) : Vendor::query()->findOrFail($data['party_id']);
            $bank = BankAccount::query()->findOrFail($data['bank_account_id']);

            if ($party->is_archived) {
                throw new PartyArchived;
            }

            if ($bank->is_archived) {
                throw new InvalidBankAccount('The bank account is archived.');
            }

            $date = CarbonImmutable::parse($data['payment_date']);
            $crossCurrency = $bank->currency !== $party->currency;
            $bankAmount = $data['bank_amount'] ?? null;

            if ($crossCurrency && $bankAmount === null) {
                throw new InvalidBankAmount("{$party->name} uses {$party->currency} and the bank account is in {$bank->currency}: give the {$bank->currency} amount that reached the bank.");
            }

            if (! $crossCurrency && $bankAmount !== null && $bankAmount !== $data['amount']) {
                throw new InvalidBankAmount('The bank account is in the payment\'s currency, so the bank amount must equal the payment amount.');
            }

            $rate = $this->rates->resolve($party->currency, $date, $data['fx_rate'] ?? null);
            $bankRate = $crossCurrency ? $this->rates->resolve($bank->currency, $date, $data['bank_fx_rate'] ?? null) : null;
            $control = $party instanceof Customer
                ? ($party->receivable_account_id ?? $this->systemAccounts->id(SystemAccounts::RECEIVABLE))
                : ($party->payable_account_id ?? $this->systemAccounts->id(SystemAccounts::PAYABLE));

            $payment = new Payment;
            $payment->fill([
                'direction' => $direction,
                'customer_id' => $received ? $party->id : null,
                'vendor_id' => $received ? null : $party->id,
                'payment_date' => $date->format('Y-m-d'),
                'bank_account_id' => $bank->id,
                'control_account_id' => $control,
                'currency' => $party->currency,
                'fx_rate' => $rate->value,
                'amount_minor' => $data['amount'],
                'bank_currency' => $crossCurrency ? $bank->currency : null,
                'bank_amount_minor' => $crossCurrency ? $bankAmount : null,
                'bank_fx_rate' => $bankRate?->value,
                'method' => PaymentMethod::from($data['method']),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => PaymentStatus::Draft,
                'created_by' => Actor::id(),
            ])->save();

            $number = $this->numbers->next('payment');
            $base = new Currency($this->context->tenant()->base_currency);

            $builder = (new JournalEntryBuilder(
                $base,
                $date->toDateTimeImmutable(),
                ($received ? 'Payment received ' : 'Payment made ')."{$number} · {$party->name}",
            ))->source(new SourceRef('payment', $payment->id))->reference($data['reference'] ?? $number);

            $partySide = $payment->amount();
            $bankSide = $crossCurrency ? Money::of((int) $bankAmount, $bank->currency) : $partySide;
            $bankSideRate = $bankRate ?? $rate;
            $partyBase = $rate->convert($partySide, $base);
            $bankBase = $bankSideRate->convert($bankSide, $base);

            if ($received) {
                $builder->debit($bank->account_id, $bankSide, self::lineRate($bankSideRate, $bankSide, $base))
                    ->credit($control, $partySide, self::lineRate($rate, $partySide, $base));
            } else {
                $builder->debit($control, $partySide, self::lineRate($rate, $partySide, $base))
                    ->credit($bank->account_id, $bankSide, self::lineRate($bankSideRate, $bankSide, $base));
            }

            $this->addConversionDifference($builder, $received, $bankBase, $partyBase, $base);

            $posted = $this->post->execute($builder->build());

            $payment->forceFill([
                'number' => $number,
                'status' => PaymentStatus::Posted,
                'journal_entry_id' => $posted->id,
                'base_amount_minor' => $partyBase->amount,
                'posted_at' => CarbonImmutable::now(),
            ])->save();

            $this->audit->record(AuditEvent::Posted, $payment, null, $payment->auditSnapshot());

            $this->allocate($payment, $data['allocations'] ?? [], $date);

            return $payment;
        });
    }

    private static function lineRate(ExchangeRate $rate, Money $amount, Currency $base): ?ExchangeRate
    {
        return $amount->currency->equals($base) ? null : $rate;
    }

    /**
     * Each line here is alone in its builder group, so its base amount is
     * exactly its own rounded conversion and the difference below balances
     * the entry to the minor unit. Received: the bank is debited bankBase and
     * the control account credited partyBase, so a positive difference is a
     * gain. Made: the signs flip.
     */
    private function addConversionDifference(JournalEntryBuilder $builder, bool $received, Money $bankBase, Money $partyBase, Currency $base): void
    {
        $difference = $bankBase->amount - $partyBase->amount;

        if ($difference === 0) {
            return;
        }

        $fx = $this->systemAccounts->id(SystemAccounts::FX_GAIN_LOSS);
        $amount = Money::of(abs($difference), $base);
        $gain = $received ? $difference > 0 : $difference < 0;

        if ($gain) {
            $builder->credit($fx, $amount, null, 'Realised FX gain on conversion');
        } else {
            $builder->debit($fx, $amount, null, 'Realised FX loss on conversion');
        }
    }

    /**
     * @param  list<array{document_id: int, amount: int}>  $allocations
     */
    private function allocate(Payment $payment, array $allocations, CarbonImmutable $date): void
    {
        $amounts = [];
        foreach ($allocations as $row) {
            $amounts[$row['document_id']] = ($amounts[$row['document_id']] ?? 0) + $row['amount'];
        }
        ksort($amounts);

        $model = $payment->direction === PaymentDirection::Received ? Invoice::class : Bill::class;

        foreach ($amounts as $documentId => $amount) {
            $target = $model::query()->lockForUpdate()->findOrFail($documentId);
            // A payment may be dated before the document it settles (a
            // deposit); the allocation is then dated on the document.
            $this->allocator->allocate($payment, $target, $amount, $date->max($target->documentDate()));
        }
    }
}
