<?php

declare(strict_types=1);

use App\Actions\Documents\VoidDocument;
use App\Actions\Payments\AllocatePayment;
use App\Actions\Payments\ReversePayment;
use App\Actions\Sales\IssueCreditNote;
use App\Actions\Sales\SaveCreditNoteDraft;
use App\Documents\Settlement;
use App\Exceptions\DocumentHasAllocations;
use App\Exceptions\DocumentTotalZero;
use App\Ledger\Queries\TrialBalance;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\JournalLine;
use Carbon\CarbonImmutable;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

/*
| The posting arithmetic of the sales cycle, below the HTTP layer: what each
| step posts, and that the receivable account always equals what is open on
| the invoices. The HTTP version of the phase 4 gate is in GateTest.
*/

beforeEach(function (): void {
    $this->tenant = LedgerFixtures::tenant();
    LedgerFixtures::actAs($this->tenant);
});

function receivable(): int
{
    return Account::query()->where('code', '1200')->firstOrFail()->balanceAsOf(CarbonImmutable::parse('2026-12-31'))->amount;
}

function trialBalanceNets(): bool
{
    $tb = app(TrialBalance::class)->between(null, CarbonImmutable::parse('2026-12-31'));

    return $tb['total_debit']->equals($tb['total_credit']);
}

/**
 * @return array<string, array{debit: int, credit: int}> account code → base amounts
 */
function entryLines(int $entryId): array
{
    $lines = [];
    foreach (JournalLine::query()->with('account')->where('journal_entry_id', $entryId)->get() as $line) {
        $code = (string) $line->account?->code;
        $lines[$code] ??= ['debit' => 0, 'credit' => 0];
        $lines[$code]['debit'] += $line->base_debit_minor;
        $lines[$code]['credit'] += $line->base_credit_minor;
    }

    return $lines;
}

it('issues an invoice with a discount and tax and posts it in balance', function (): void {
    $vat = SalesFixtures::taxRate('17.5000');
    $customer = SalesFixtures::customer();

    // 1 × 1,000.00 with VAT, 3 × 33.33 without; 10.00 discount.
    $invoice = SalesFixtures::issuedInvoice($customer, [[1_000_00, '1', $vat], [33_33, '3']], discount: 10_00);

    // Discount split 1000.00 : 99.99 → 9.09 and 0.91; VAT 17.5 % of 990.91 = 173.41.
    expect($invoice->subtotal_minor)->toBe(1_099_99)
        ->and($invoice->discount_minor)->toBe(10_00)
        ->and($invoice->tax_minor)->toBe(173_41)
        ->and($invoice->total_minor)->toBe(1_099_99 - 10_00 + 173_41)
        ->and($invoice->number)->toBe('INV-00001')
        ->and($invoice->base_total_minor)->toBe($invoice->total_minor);

    $lines = entryLines((int) $invoice->journal_entry_id);
    expect($lines['1200'])->toBe(['debit' => $invoice->total_minor, 'credit' => 0])
        ->and($lines['4100']['credit'])->toBe(1_099_99 - 10_00)
        ->and($lines['2120']['credit'])->toBe(173_41)
        ->and(receivable())->toBe($invoice->total_minor)
        ->and(trialBalanceNets())->toBeTrue();
});

it('numbers invoices without gaps, giving a number back when issuing fails', function (): void {
    $customer = SalesFixtures::customer();

    expect(SalesFixtures::issuedInvoice($customer)->number)->toBe('INV-00001');

    // A zero-total invoice cannot post; its number must not be used up.
    expect(fn () => SalesFixtures::issuedInvoice($customer, [[0]]))->toThrow(DocumentTotalZero::class);

    expect(SalesFixtures::issuedInvoice($customer)->number)->toBe('INV-00002');
});

it('keeps the receivable equal to what is open through part payment, credit and reversal', function (): void {
    $vat = SalesFixtures::taxRate('10.0000');
    $customer = SalesFixtures::customer();
    $invoice = SalesFixtures::issuedInvoice($customer, [[500_00, '2', $vat]]); // 1,000.00 + 100.00 VAT

    $payment = SalesFixtures::received($customer, 400_00, [['document_id' => $invoice->id, 'amount' => 400_00]]);
    expect(Settlement::open($invoice))->toBe(700_00)
        ->and(receivable())->toBe(700_00);

    // Credit 2 × 100.00 + VAT = 220.00 against the invoice.
    $draft = app(SaveCreditNoteDraft::class)->execute(null, [
        'customer_id' => $customer->id,
        'invoice_id' => $invoice->id,
        'issue_date' => '2026-07-25',
        'lines' => [['description' => 'Returned', 'quantity' => '2', 'unit_price' => 100_00, 'account_id' => LedgerFixtures::account('4100'), 'tax_rate_id' => $vat->id]],
    ]);
    $credit = app(IssueCreditNote::class)->execute($draft);

    expect($credit->total_minor)->toBe(220_00)
        ->and(Settlement::open($invoice))->toBe(480_00)
        ->and(Settlement::unallocated($credit))->toBe(0)
        ->and(receivable())->toBe(480_00)
        ->and(trialBalanceNets())->toBeTrue();

    // Something is allocated, so the invoice cannot be voided.
    expect(fn () => app(VoidDocument::class)->execute($invoice))->toThrow(DocumentHasAllocations::class);

    app(ReversePayment::class)->execute($payment);
    expect(Settlement::open($invoice))->toBe(880_00)
        ->and(receivable())->toBe(880_00)
        ->and(trialBalanceNets())->toBeTrue();
});

it('holds an overpayment as customer credit and applies it later', function (): void {
    $customer = SalesFixtures::customer();
    $first = SalesFixtures::issuedInvoice($customer, [[300_00]]);

    $payment = SalesFixtures::received($customer, 500_00, [['document_id' => $first->id, 'amount' => 300_00]]);
    expect(Settlement::unallocated($payment))->toBe(200_00)
        ->and(receivable())->toBe(-200_00);

    $second = SalesFixtures::issuedInvoice($customer, [[150_00]], '2026-08-01');
    app(AllocatePayment::class)->execute($payment, [['document_id' => $second->id, 'amount' => 150_00]], CarbonImmutable::parse('2026-08-02'));

    expect(Settlement::open($second))->toBe(0)
        ->and(Settlement::unallocated($payment))->toBe(50_00)
        ->and(receivable())->toBe(-50_00);
});

it('voids an unpaid invoice by reversing its entry', function (): void {
    $invoice = SalesFixtures::issuedInvoice(SalesFixtures::customer());

    $void = app(VoidDocument::class)->execute($invoice);

    expect($void->status->value)->toBe('void')
        ->and($void->void_entry_id)->not->toBeNull()
        ->and(receivable())->toBe(0)
        ->and(Invoice::query()->count())->toBe(1);
});

it('posts realised FX when a foreign invoice is settled at another rate', function (): void {
    $customer = SalesFixtures::customer('EUR');
    $eurBank = SalesFixtures::foreignBank('EUR');

    // Invoice 1,000.00 EUR at 1.10 → 1,100.00 USD receivable.
    $invoice = SalesFixtures::issuedInvoice($customer, [[1_000_00]], fxRate: '1.10');
    expect($invoice->base_total_minor)->toBe(1_100_00);

    // Paid in two parts, at 1.15 and 1.05.
    SalesFixtures::received($customer, 400_00, [['document_id' => $invoice->id, 'amount' => 400_00]], fxRate: '1.15', bank: $eurBank);
    SalesFixtures::received($customer, 600_00, [['document_id' => $invoice->id, 'amount' => 600_00]], '2026-07-25', fxRate: '1.05', bank: $eurBank);

    // 400 × 0.05 gain = 20.00; 600 × −0.05 loss = −30.00; net loss 10.00.
    $fx = Account::query()->where('code', '4910')->firstOrFail()->balanceAsOf(CarbonImmutable::parse('2026-12-31'))->amount;

    expect(Settlement::open($invoice))->toBe(0)
        ->and(receivable())->toBe(0)
        ->and($fx)->toBe(10_00) // debit-positive: a net loss
        ->and(trialBalanceNets())->toBeTrue();
});
