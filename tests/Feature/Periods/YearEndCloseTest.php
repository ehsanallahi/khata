<?php

declare(strict_types=1);

use App\Actions\Periods\OpenFiscalYear;
use App\Enums\TenantRole;
use App\Ledger\Queries\TrialBalance;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Models\User;
use App\Reports\BalanceSheet;
use App\Reports\ProfitAndLoss;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Ledger\LedgerFixtures;

/*
| FR-8.2 year-end close: income and expense move to retained earnings in one
| entry on the last day, every period closes, the next year opens, and the
| Profit and Loss for the closed year still shows its result.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->year = FiscalYear::query()->where('starts_on', '2026-01-01')->firstOrFail();
    // The 2026 year has ended by then; the tenant above was created in July.
    $this->travelTo(CarbonImmutable::parse('2027-01-15 10:00:00', 'UTC'));
    $this->close = fn (?User $as = null) => $this->actingAsMember($as ?? $this->owner, $this->tenant)
        ->postJson("/api/v1/fiscal-years/{$this->year->id}/close");
});

function yearEndBalance(string $code, string $asOf = '2026-12-31'): int
{
    return Account::query()->where('code', $code)->firstOrFail()->balanceAsOf(CarbonImmutable::parse($asOf))->amount;
}

it('moves the year\'s profit to retained earnings and opens the next year', function (): void {
    LedgerFixtures::post(1_000_00, '2026-03-10', '1120', '4100'); // sales
    LedgerFixtures::post(300_00, '2026-06-10', '5200', '1120');   // rent

    ($this->close)()->assertOk()
        ->assertJsonPath('data.type', 'fiscal-years')
        ->assertJsonPath('data.attributes.status', 'closed');

    $year = $this->year->fresh();
    $entry = JournalEntry::query()->findOrFail($year->closing_entry_id);
    $pl = app(ProfitAndLoss::class)->between(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));
    $bs = app(BalanceSheet::class)->asOf(CarbonImmutable::parse('2026-12-31'));
    $tb = app(TrialBalance::class)->between(null, CarbonImmutable::parse('2026-12-31'));

    expect($entry->entry_date->format('Y-m-d'))->toBe('2026-12-31')
        ->and($entry->source_type)->toBe('year_end_close')
        ->and(yearEndBalance('4100'))->toBe(0)
        ->and(yearEndBalance('5200'))->toBe(0)
        ->and(yearEndBalance('3200'))->toBe(-700_00) // credit: retained profit
        // The P&L leaves the closing entry out, so the closed year keeps its result.
        ->and($pl['net_profit']->amount)->toBe(700_00)
        ->and($bs['current_earnings']->amount)->toBe(0)
        ->and($bs['total_assets']->equals($bs['total_liabilities_and_equity']))->toBeTrue()
        ->and($tb['total_debit']->equals($tb['total_credit']))->toBeTrue()
        ->and(Period::query()->where('fiscal_year_id', $year->id)->where('status', 'open')->count())->toBe(0)
        ->and(FiscalYear::query()->where('starts_on', '2027-01-01')->firstOrFail()->periods()->count())->toBe(12)
        ->and(AuditLog::query()->where('auditable_type', 'fiscal-years')->where('auditable_id', $year->id)->where('event', 'closed')->exists())->toBeTrue();
});

it('debits retained earnings for a loss', function (): void {
    LedgerFixtures::post(200_00, '2026-03-10', '1120', '4100');
    LedgerFixtures::post(500_00, '2026-04-10', '5300', '1120');

    ($this->close)()->assertOk();

    expect(yearEndBalance('3200'))->toBe(300_00)
        ->and(yearEndBalance('5300'))->toBe(0);
});

it('closes a year with no income or expense without posting', function (): void {
    ($this->close)()->assertOk()->assertJsonPath('data.attributes.closing_entry_id', null);
});

it('lets only an owner close a year', function (): void {
    $accountant = LedgerFixtures::member($this->tenant, TenantRole::Accountant);

    ($this->close)($accountant)->assertForbidden();
});

it('refuses to close a year twice, or to reopen one of its periods', function (): void {
    LedgerFixtures::post(100_00, '2026-03-10', '1120', '4100');
    ($this->close)()->assertOk();

    ($this->close)()->assertUnprocessable()->assertJsonPath('code', 'fiscal_year_closed');

    $march = LedgerFixtures::period('2026-03-15');
    $this->actingAsMember($this->owner, $this->tenant)->postJson("/api/v1/periods/{$march->id}/reopen")
        ->assertUnprocessable()->assertJsonPath('code', 'fiscal_year_closed');
});

it('refuses raw SQL that reopens a closed year or its periods', function (): void {
    ($this->close)()->assertOk();

    // Each in its own savepoint: a failed statement aborts the enclosing transaction.
    expect(fn () => DB::transaction(fn () => DB::table('fiscal_years')->where('id', $this->year->id)->update(['status' => 'open', 'closed_at' => null])))
        ->toThrow(QueryException::class, 'fiscal_year_closed');
    expect(fn () => DB::transaction(fn () => DB::table('periods')->where('fiscal_year_id', $this->year->id)->update(['status' => 'open'])))
        ->toThrow(QueryException::class, 'fiscal_year_closed');
});

// The year-end posting path for ClosedPeriodsRejectPostingsTest: it always
// posts on the year's last day, so it is tested here rather than in March.
it('refuses to post the closing entry into a closed or locked last period', function (string $action): void {
    LedgerFixtures::post(100_00, '2026-03-10', '1120', '4100');
    $december = LedgerFixtures::period('2026-12-15');
    $this->actingAsMember($this->owner, $this->tenant)->postJson("/api/v1/periods/{$december->id}/{$action}")->assertOk();
    $posted = JournalEntry::query()->where('status', 'posted')->count();

    ($this->close)()->assertUnprocessable()->assertJsonPath('code', 'period_not_open');
    expect($this->year->fresh()->status->value)->toBe('open')
        ->and(JournalEntry::query()->where('status', 'posted')->count())->toBe($posted);
})->with(['close', 'lock'])->group('invariants');

it('refuses to close a year before its last day is over', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-31 10:00:00', 'UTC'));

    ($this->close)()->assertUnprocessable()->assertJsonPath('code', 'period_not_ended');
});

it('closes years in order', function (): void {
    $next = app(OpenFiscalYear::class)->execute(2027);

    $this->actingAsMember($this->owner, $this->tenant)->postJson("/api/v1/fiscal-years/{$next->id}/close")
        ->assertUnprocessable()->assertJsonPath('code', 'year_end_not_ready');
});
