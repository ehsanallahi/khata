<?php

declare(strict_types=1);

use App\Actions\Purchases\RecordExpense;
use App\Models\TaxRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->as = fn () => $this->actingAsMember($this->owner, $this->tenant);
});

it('produces profit and loss and balance sheet with comparatives and exports', function (): void {
    $customer = SalesFixtures::customer();
    $vendor = SalesFixtures::vendor();

    // Prior period (2026-06)
    SalesFixtures::issuedInvoice($customer, [[200_00]], '2026-06-10');
    SalesFixtures::approvedBill($vendor, 50_00, '2026-06-15');

    // Current period (2026-07)
    SalesFixtures::issuedInvoice($customer, [[500_00]], '2026-07-05');
    SalesFixtures::approvedBill($vendor, 120_00, '2026-07-10');
    app(RecordExpense::class)->execute([
        'bank_account_id' => SalesFixtures::bank()->id,
        'expense_date' => '2026-07-12',
        'lines' => [['description' => 'Courier', 'quantity' => '1', 'unit_price' => 30_00, 'account_id' => LedgerFixtures::account('5800')]],
    ]);

    // P&L with previous-period comparative
    ($this->as)()->getJson('/api/v1/reports/profit-loss?from=2026-07-01&to=2026-07-31&compare=previous')
        ->assertOk()
        ->assertJsonPath('data.attributes.total_income.amount', 500_00)
        ->assertJsonPath('data.attributes.total_expenses.amount', 150_00)
        ->assertJsonPath('data.attributes.net_profit.amount', 350_00)
        ->assertJsonPath('data.attributes.compare_total_income.amount', 200_00)
        ->assertJsonPath('data.attributes.compare_total_expenses.amount', 50_00)
        ->assertJsonPath('data.attributes.compare_net_profit.amount', 150_00);

    // Balance sheet as at 2026-07-31: Assets = Liabilities + Equity (including 500_00 cumulative earnings)
    $bs = ($this->as)()->getJson('/api/v1/reports/balance-sheet?as_of=2026-07-31&compare_as_of=2026-06-30')
        ->assertOk()
        ->json('data.attributes');

    expect($bs['current_earnings']['amount'])->toBe(500_00)
        ->and($bs['total_assets']['amount'])->toBe($bs['total_liabilities_and_equity']['amount'])
        ->and($bs['compare_total_assets']['amount'])->toBe($bs['compare_total_liabilities_and_equity']['amount']);

    // CSV and PDF exports across Trial Balance, P&L, Balance Sheet, General Ledger
    ($this->as)()->get('/api/v1/reports/trial-balance?to=2026-07-31&export=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    ($this->as)()->get('/api/v1/reports/profit-loss?from=2026-07-01&to=2026-07-31&export=csv')->assertOk();
    ($this->as)()->get('/api/v1/reports/profit-loss?from=2026-07-01&to=2026-07-31&export=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    ($this->as)()->get('/api/v1/reports/balance-sheet?as_of=2026-07-31&export=csv')->assertOk();
    ($this->as)()->get('/api/v1/reports/balance-sheet?as_of=2026-07-31&export=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

    $arAccountId = LedgerFixtures::account('1200');
    ($this->as)()->getJson("/api/v1/reports/general-ledger?account_id={$arAccountId}&from=2026-07-01&to=2026-07-31")
        ->assertOk()
        ->assertJsonPath('data.attributes.opening.amount', 200_00)
        ->assertJsonPath('data.attributes.closing.amount', 700_00)
        ->assertJsonPath('data.attributes.meta.from', 1)
        ->assertJsonPath('data.attributes.meta.to', fn (int $to): bool => $to >= 1);
    ($this->as)()->get("/api/v1/reports/general-ledger?account_id={$arAccountId}&from=2026-07-01&to=2026-07-31&export=csv")->assertOk();
    ($this->as)()->get("/api/v1/reports/general-ledger?account_id={$arAccountId}&from=2026-07-01&to=2026-07-31&export=pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('buckets aged receivables and payables and reconciles to control accounts', function (): void {
    $customer = SalesFixtures::customer();
    $vendor = SalesFixtures::vendor();

    // Due 2026-07-31 (current), 2026-07-10 (1-30), 2026-06-15 (31-60), 2026-05-10 (61-90), 2026-03-01 (over 90)
    SalesFixtures::issuedInvoice($customer, [[100_00]], '2026-07-01'); // due 2026-07-31
    SalesFixtures::issuedInvoice($customer, [[200_00]], '2026-06-10'); // due 2026-07-10
    SalesFixtures::issuedInvoice($customer, [[300_00]], '2026-05-16'); // due 2026-06-15
    SalesFixtures::issuedInvoice($customer, [[400_00]], '2026-04-10'); // due 2026-05-10
    SalesFixtures::issuedInvoice($customer, [[500_00]], '2026-01-30'); // due 2026-03-01
    // Unallocated receipt of 50_00 reduces current bucket
    SalesFixtures::received($customer, 50_00, [], '2026-07-15');

    ($this->as)()->getJson('/api/v1/reports/aged-receivables?as_of=2026-07-31')
        ->assertOk()
        ->assertJsonPath('data.attributes.totals.current.amount', 50_00)
        ->assertJsonPath('data.attributes.totals.days_1_30.amount', 200_00)
        ->assertJsonPath('data.attributes.totals.days_31_60.amount', 300_00)
        ->assertJsonPath('data.attributes.totals.days_61_90.amount', 400_00)
        ->assertJsonPath('data.attributes.totals.over_90.amount', 500_00)
        ->assertJsonPath('data.attributes.totals.total.amount', 1450_00);

    $bill = SalesFixtures::approvedBill($vendor, 250_00, '2026-06-15');
    $days = (int) $bill->due_date->diffInDays(CarbonImmutable::parse('2026-07-31'), false);
    $expectedBucket = match (true) {
        $days <= 0 => 'current',
        $days <= 30 => 'days_1_30',
        $days <= 60 => 'days_31_60',
        $days <= 90 => 'days_61_90',
        default => 'over_90',
    };
    ($this->as)()->getJson('/api/v1/reports/aged-payables?as_of=2026-07-31')
        ->assertOk()
        ->assertJsonPath("data.attributes.totals.{$expectedBucket}.amount", 250_00)
        ->assertJsonPath('data.attributes.totals.total.amount', 250_00);

    ($this->as)()->get('/api/v1/reports/aged-receivables?as_of=2026-07-31&export=csv')->assertOk();
    ($this->as)()->get('/api/v1/reports/aged-payables?as_of=2026-07-31&export=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('groups collected and paid tax by rate in the tax summary', function (): void {
    $customer = SalesFixtures::customer();
    $vendor = SalesFixtures::vendor();
    $tax = SalesFixtures::taxRate('10.0000');

    SalesFixtures::issuedInvoice($customer, [[100_00, '1', $tax]], '2026-07-05');
    SalesFixtures::approvedBill($vendor, 40_00, '2026-07-10', tax: $tax);

    $taxRow = TaxRate::query()->findOrFail($tax->id);

    ($this->as)()->getJson('/api/v1/reports/tax-summary?from=2026-07-01&to=2026-07-31')
        ->assertOk()
        ->assertJsonPath('data.attributes.totals.sales_net.amount', 100_00)
        ->assertJsonPath('data.attributes.totals.collected_tax.amount', 10_00)
        ->assertJsonPath('data.attributes.totals.purchases_net.amount', 40_00)
        ->assertJsonPath('data.attributes.totals.paid_tax.amount', 4_00)
        ->assertJsonPath('data.attributes.totals.net_tax.amount', 6_00)
        ->assertJsonPath('data.attributes.rows.0.name', $taxRow->name);

    ($this->as)()->get('/api/v1/reports/tax-summary?from=2026-07-01&to=2026-07-31&export=csv')->assertOk();
    ($this->as)()->get('/api/v1/reports/tax-summary?from=2026-07-01&to=2026-07-31&export=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
});
