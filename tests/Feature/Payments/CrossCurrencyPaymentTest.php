<?php

declare(strict_types=1);

use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\ReversePayment;
use App\Documents\Settlement;
use App\Ledger\Queries\TrialBalance;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\JournalLine;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

/*
| FR-5.3: a payment whose bank account is in another currency than the party.
| Base USD throughout. Total realised FX must always come out as
| (base value at the bank) − (base value on the document), split between the
| conversion line on the payment and the allocator's settlement entry.
*/

beforeEach(function (): void {
    $this->tenant = LedgerFixtures::tenant();
    LedgerFixtures::actAs($this->tenant);
});

function balanceOf(string $code): int
{
    return Account::query()->where('code', $code)->firstOrFail()->balanceAsOf(CarbonImmutable::parse('2026-12-31'))->amount;
}

function crossTrialBalanceNets(): bool
{
    $tb = app(TrialBalance::class)->between(null, CarbonImmutable::parse('2026-12-31'));

    return $tb['total_debit']->equals($tb['total_credit']);
}

/**
 * @param  list<array{document_id: int, amount: int}>  $allocations
 */
function crossPayment(string $direction, int $partyId, int $amount, int $bankAmount, string $rate, BankAccount $bank, array $allocations, ?string $bankRate = null): Payment
{
    return app(RecordPayment::class)->execute([
        'direction' => $direction,
        'party_id' => $partyId,
        'payment_date' => '2026-07-20',
        'bank_account_id' => $bank->id,
        'amount' => $amount,
        'fx_rate' => $rate,
        'bank_amount' => $bankAmount,
        'bank_fx_rate' => $bankRate,
        'method' => 'bank_transfer',
        'allocations' => $allocations,
    ]);
}

it('settles a EUR invoice from a USD receipt and realises bank value minus invoice value', function (): void {
    $customer = SalesFixtures::customer('EUR');
    // 1,000.00 EUR at 1.10 → 1,100.00 USD receivable.
    $invoice = SalesFixtures::issuedInvoice($customer, [[1_000_00]], fxRate: '1.10');

    // 1,120.00 USD reached the bank; the market rate that day was 1.15.
    $payment = crossPayment('received', $customer->id, 1_000_00, 1_120_00, '1.15', SalesFixtures::bank(), [
        ['document_id' => $invoice->id, 'amount' => 1_000_00],
    ]);

    // Conversion: 1,120 at the bank − 1,150 at market = 30.00 loss.
    // Settlement: 1,150 at market − 1,100 on the invoice = 50.00 gain.
    $lines = JournalLine::query()->where('journal_entry_id', $payment->journal_entry_id)->get();

    expect($payment->bank_currency)->toBe('USD')
        ->and($payment->bank_amount_minor)->toBe(1_120_00)
        ->and($payment->base_amount_minor)->toBe(1_150_00)
        ->and($lines)->toHaveCount(3)
        ->and(Settlement::open($invoice))->toBe(0)
        ->and(balanceOf('1200'))->toBe(0)
        ->and(balanceOf('1120'))->toBe(1_120_00)
        ->and(balanceOf('4910'))->toBe(-20_00) // debit-positive: a net 20.00 gain
        ->and(crossTrialBalanceNets())->toBeTrue();
});

it('pays a EUR bill from a USD account', function (): void {
    $vendor = SalesFixtures::vendor('EUR');
    // 500.00 EUR at 1.10 → 550.00 USD payable.
    $bill = SalesFixtures::approvedBill($vendor, 500_00, fxRate: '1.10');

    // 560.00 USD left the bank; the market rate was 1.13 (565.00).
    crossPayment('made', $vendor->id, 500_00, 560_00, '1.13', SalesFixtures::bank(), [
        ['document_id' => $bill->id, 'amount' => 500_00],
    ]);

    // Paid 560 for a 550 liability: a net 10.00 loss.
    expect(Settlement::open($bill))->toBe(0)
        ->and(balanceOf('2110'))->toBe(0)
        ->and(balanceOf('4910'))->toBe(10_00)
        ->and(crossTrialBalanceNets())->toBeTrue();
});

it('settles a EUR invoice into a GBP account, converting each side at its own rate', function (): void {
    $customer = SalesFixtures::customer('EUR');
    $gbp = SalesFixtures::foreignBank('GBP');
    $invoice = SalesFixtures::issuedInvoice($customer, [[100_00]], fxRate: '1.10'); // 110.00 USD

    // 85.00 GBP at 1.30 = 110.50 USD reached the bank; EUR was 1.12 (112.00).
    $payment = crossPayment('received', $customer->id, 100_00, 85_00, '1.12', $gbp, [
        ['document_id' => $invoice->id, 'amount' => 100_00],
    ], bankRate: '1.30');

    expect($payment->bank_fx_rate)->toBe('1.30000000')
        ->and(Settlement::open($invoice))->toBe(0)
        ->and(balanceOf('1200'))->toBe(0)
        ->and(balanceOf('1130'))->toBe(110_50)
        ->and(balanceOf('4910'))->toBe(-50) // 110.50 − 110.00: a 0.50 gain
        ->and(crossTrialBalanceNets())->toBeTrue();
});

it('posts no conversion line when both sides convert to the same base amount', function (): void {
    $customer = SalesFixtures::customer('EUR');
    $invoice = SalesFixtures::issuedInvoice($customer, [[100_00]], fxRate: '1.10');

    $payment = crossPayment('received', $customer->id, 100_00, 110_00, '1.10', SalesFixtures::bank(), [
        ['document_id' => $invoice->id, 'amount' => 100_00],
    ]);

    expect(JournalLine::query()->where('journal_entry_id', $payment->journal_entry_id)->count())->toBe(2)
        ->and(balanceOf('4910'))->toBe(0);
});

it('unwinds both FX postings when a cross-currency payment is reversed', function (): void {
    $customer = SalesFixtures::customer('EUR');
    $invoice = SalesFixtures::issuedInvoice($customer, [[1_000_00]], fxRate: '1.10');
    $payment = crossPayment('received', $customer->id, 1_000_00, 1_120_00, '1.15', SalesFixtures::bank(), [
        ['document_id' => $invoice->id, 'amount' => 1_000_00],
    ]);

    app(ReversePayment::class)->execute($payment);

    expect(Settlement::open($invoice))->toBe(1_000_00)
        ->and(balanceOf('1200'))->toBe(1_100_00)
        ->and(balanceOf('1120'))->toBe(0)
        ->and(balanceOf('4910'))->toBe(0)
        ->and(crossTrialBalanceNets())->toBeTrue();
});
