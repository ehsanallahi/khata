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
use App\Exceptions\PartyArchived;
use App\Exceptions\PartyCurrencyMismatch;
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

/**
 * FR-5.1, FR-5.2: record a payment and allocate it across open documents.
 *
 * Received: Dr bank / Cr receivable. Made: Dr payable / Cr bank. The whole
 * amount goes to the control account; allocations then say which documents
 * it settles, and any remainder is the party's credit there. The payment is
 * in the party's currency, which must also be the bank account's.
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
     * @param  array{direction: string, party_id: int, payment_date: string, bank_account_id: int, amount: int, fx_rate?: string|null, method: string, reference?: string|null, notes?: string|null, allocations?: list<array{document_id: int, amount: int}>}  $data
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

            if ($bank->currency !== $party->currency) {
                throw new PartyCurrencyMismatch("{$party->name} uses {$party->currency}; the bank account is in {$bank->currency}.");
            }

            $date = CarbonImmutable::parse($data['payment_date']);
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
                'fx_rate' => $this->rates->resolve($party->currency, $date, $data['fx_rate'] ?? null)->value,
                'amount_minor' => $data['amount'],
                'method' => PaymentMethod::from($data['method']),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => PaymentStatus::Draft,
                'created_by' => Actor::id(),
            ])->save();

            $number = $this->numbers->next('payment');
            $base = new Currency($this->context->tenant()->base_currency);
            $rate = $payment->currency === $base->code ? null : $payment->rate();

            $builder = (new JournalEntryBuilder(
                $base,
                $date->toDateTimeImmutable(),
                ($received ? 'Payment received ' : 'Payment made ')."{$number} · {$party->name}",
            ))->source(new SourceRef('payment', $payment->id))->reference($data['reference'] ?? $number);

            if ($received) {
                $builder->debit($bank->account_id, $payment->amount(), $rate)->credit($control, $payment->amount(), $rate);
            } else {
                $builder->debit($control, $payment->amount(), $rate)->credit($bank->account_id, $payment->amount(), $rate);
            }

            $entry = $builder->build();
            $posted = $this->post->execute($entry);

            $payment->forceFill([
                'number' => $number,
                'status' => PaymentStatus::Posted,
                'journal_entry_id' => $posted->id,
                'base_amount_minor' => $entry->lines[0]->baseAmount->amount,
                'posted_at' => CarbonImmutable::now(),
            ])->save();

            $this->audit->record(AuditEvent::Posted, $payment, null, $payment->auditSnapshot());

            $this->allocate($payment, $data['allocations'] ?? [], $date);

            return $payment;
        });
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
