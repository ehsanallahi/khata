<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Ledger\Queries\TrialBalance;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

/*
| §3 unrealised revaluation: open foreign receivables and payables are
| re-measured at the period-end rate in an entry on the last day, reversed on
| the first day of the next period, so realised FX on settlement is untouched.
| Base USD; 4930 is Unrealised FX gain/loss, 4910 realised.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->july = LedgerFixtures::period('2026-07-15');
    // July has ended by then; the tenant above was created mid-July.
    $this->travelTo(CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'));
    $this->revalue = fn (?User $as = null, ?int $period = null) => $this->actingAsMember($as ?? $this->owner, $this->tenant)
        ->postJson('/api/v1/periods/'.($period ?? $this->july->id).'/revalue');
});

function balanceAt(string $code, string $date): int
{
    return Account::query()->where('code', $code)->firstOrFail()->balanceAsOf(CarbonImmutable::parse($date))->amount;
}

function revaluationNets(string $date): bool
{
    $tb = app(TrialBalance::class)->between(null, CarbonImmutable::parse($date));

    return $tb['total_debit']->equals($tb['total_credit']);
}

it('revalues an open EUR invoice at the period-end rate and reverses it the next day', function (): void {
    $customer = SalesFixtures::customer('EUR');
    $invoice = SalesFixtures::issuedInvoice($customer, [[1_000_00]], '2026-07-15', fxRate: '1.10'); // 1,100.00 USD
    SalesFixtures::rate('EUR', '1.20', '2026-07-31');

    $id = ($this->revalue)()->assertCreated()
        ->assertJsonPath('data.attributes.entry_date', '2026-07-31')
        ->json('data.id');

    $entry = JournalEntry::query()->findOrFail($id);
    $reversal = JournalEntry::query()->where('reversed_entry_id', $entry->id)->firstOrFail();

    expect($entry->source_type)->toBe('fx_revaluation')
        ->and($reversal->entry_date->format('Y-m-d'))->toBe('2026-08-01')
        // At July's end the receivable is carried at 1,000 × 1.20.
        ->and(balanceAt('1200', '2026-07-31'))->toBe(1_200_00)
        ->and(balanceAt('4930', '2026-07-31'))->toBe(-100_00) // a 100.00 unrealised gain
        // From August 1st it is back at the invoice rate.
        ->and(balanceAt('1200', '2026-08-01'))->toBe(1_100_00)
        ->and(balanceAt('4930', '2026-08-01'))->toBe(0)
        ->and(revaluationNets('2026-07-31'))->toBeTrue();

    // Settled in August at 1.15: realised FX is against the invoice's 1.10, untouched by the revaluation.
    SalesFixtures::received($customer, 1_000_00, [['document_id' => $invoice->id, 'amount' => 1_000_00]], '2026-08-10', fxRate: '1.15', bank: SalesFixtures::foreignBank('EUR'));

    expect(balanceAt('4910', '2026-12-31'))->toBe(-50_00)
        ->and(balanceAt('4930', '2026-12-31'))->toBe(0)
        ->and(balanceAt('1200', '2026-12-31'))->toBe(0);
});

it('revalues a payable the other way: a stronger euro is a loss', function (): void {
    $vendor = SalesFixtures::vendor('EUR');
    SalesFixtures::approvedBill($vendor, 500_00, '2026-07-10', fxRate: '1.10'); // 550.00 USD
    SalesFixtures::rate('EUR', '1.20', '2026-07-31');

    ($this->revalue)()->assertCreated();

    expect(balanceAt('2110', '2026-07-31'))->toBe(-600_00)
        ->and(balanceAt('4930', '2026-07-31'))->toBe(50_00);
});

it('revalues only what is still open, at the base value it is carried at', function (): void {
    $customer = SalesFixtures::customer('EUR');
    $bank = SalesFixtures::foreignBank('EUR');
    $invoice = SalesFixtures::issuedInvoice($customer, [[1_000_00]], '2026-07-15', fxRate: '1.10');
    // 400 settled in July: 600 EUR open, carried at 1,100 − 440 = 660.00.
    SalesFixtures::received($customer, 400_00, [['document_id' => $invoice->id, 'amount' => 400_00]], '2026-07-20', fxRate: '1.15', bank: $bank);
    // An unapplied 200 EUR payment at 1.10: a credit carried at 220.00.
    SalesFixtures::received($customer, 200_00, [], '2026-07-25', fxRate: '1.10', bank: $bank);
    SalesFixtures::rate('EUR', '1.20', '2026-07-31');

    ($this->revalue)()->assertCreated();

    // Invoice: 720 − 660 = +60 debit. Credit: 240 − 220 = 20 more credit. Net +40.
    $entry = JournalEntry::query()->where('source_type', 'fx_revaluation')->firstOrFail();

    expect(balanceAt('4930', '2026-07-31'))->toBe(-40_00)
        ->and($entry->lines()->count())->toBe(2)
        ->and(revaluationNets('2026-07-31'))->toBeTrue();
});

it('revalues a period once', function (): void {
    SalesFixtures::issuedInvoice(SalesFixtures::customer('EUR'), [[100_00]], '2026-07-15', fxRate: '1.10');
    SalesFixtures::rate('EUR', '1.20', '2026-07-31');

    ($this->revalue)()->assertCreated();
    ($this->revalue)()->assertUnprocessable()->assertJsonPath('code', 'revaluation_exists');
});

it('posts nothing when nothing foreign is open', function (): void {
    SalesFixtures::issuedInvoice(SalesFixtures::customer(), [[100_00]], '2026-07-15');

    ($this->revalue)()->assertNoContent();
    expect(JournalEntry::query()->where('source_type', 'fx_revaluation')->exists())->toBeFalse();
});

it('needs a rate on or before the period end', function (): void {
    SalesFixtures::issuedInvoice(SalesFixtures::customer('EUR'), [[100_00]], '2026-07-15', fxRate: '1.10');

    ($this->revalue)()->assertUnprocessable()->assertJsonPath('code', 'exchange_rate_missing');
});

it('opens the next fiscal year to take December\'s reversal', function (): void {
    SalesFixtures::issuedInvoice(SalesFixtures::customer('EUR'), [[100_00]], '2026-12-15', fxRate: '1.10');
    SalesFixtures::rate('EUR', '1.20', '2026-12-31');

    ($this->revalue)(period: LedgerFixtures::period('2026-12-15')->id)->assertCreated();

    expect(FiscalYear::query()->where('starts_on', '2027-01-01')->exists())->toBeTrue()
        ->and(JournalEntry::query()->whereNotNull('reversed_entry_id')->value('entry_date')?->format('Y-m-d'))->toBe('2027-01-01');
});

it('refuses to revalue a period that has not ended', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-07-30 10:00:00', 'UTC'));

    ($this->revalue)()->assertUnprocessable()->assertJsonPath('code', 'period_not_ended');
});

it('lets accountants revalue but not viewers', function (): void {
    SalesFixtures::issuedInvoice(SalesFixtures::customer('EUR'), [[100_00]], '2026-07-15', fxRate: '1.10');
    SalesFixtures::rate('EUR', '1.20', '2026-07-31');

    ($this->revalue)(LedgerFixtures::member($this->tenant, TenantRole::Viewer))->assertForbidden();
    ($this->revalue)(LedgerFixtures::member($this->tenant, TenantRole::Accountant))->assertCreated();
});
