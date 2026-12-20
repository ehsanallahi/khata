<?php

declare(strict_types=1);

use App\Ledger\Queries\AccountLedger;
use App\Ledger\Queries\TrialBalance;
use App\Models\Account;
use App\Models\User;
use App\Reports\BalanceSheet;
use App\Reports\ProfitAndLoss;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\Ledger\LedgerFixtures;

/*
| Phase 6 gate (SRS §10): every report reconciles to the journal at 100,000 lines.
*/

it('reconciles trial balance, profit and loss, balance sheet, and general ledger at 100,000 posted lines', function (): void {
    $owner = User::factory()->create();
    $tenant = LedgerFixtures::tenant(owner: $owner);
    LedgerFixtures::actAs($tenant);

    $period = LedgerFixtures::period('2026-07-15');
    $bankId = LedgerFixtures::account('1120');
    $arId = LedgerFixtures::account('1200');
    $apId = LedgerFixtures::account('2100');
    $equityId = LedgerFixtures::account('3100');
    $incomeId = LedgerFixtures::account('4100');
    $expenseId = LedgerFixtures::account('5500');

    // 50,000 balanced 2-line entries = 100,000 posted journal lines.
    // Insert as draft -> insert lines -> flip to posted, matching the DB triggers.
    $entryCount = 50_000;
    $now = now()->toDateTimeString();

    DB::statement('set constraints all deferred');
    // The tables grow from empty to 100,000 rows inside this one transaction.
    // If an earlier test's rollback left autovacuum recording them as empty,
    // a trigger plan cached early would scan instead of using an index. Plan
    // each trigger call afresh, and ANALYZE (it sees this transaction's rows)
    // after each bulk insert.
    DB::statement('set local plan_cache_mode = force_custom_plan');

    $pairs = [
        [$bankId, $incomeId, 1_500],
        [$expenseId, $bankId, 600],
        [$arId, $incomeId, 2_000],
        [$expenseId, $apId, 800],
        [$bankId, $equityId, 5_000],
    ];

    $entryIds = [];
    foreach (array_chunk(range(1, $entryCount), 5_000) as $chunk) {
        $rows = [];
        foreach ($chunk as $i) {
            $day = sprintf('2026-07-%02d', (($i - 1) % 28) + 1);
            $rows[] = [
                'tenant_id' => $tenant->id,
                'period_id' => $period->id,
                'entry_number' => null,
                'entry_date' => $day,
                'description' => "Bulk entry {$i}",
                'status' => 'draft',
                'source_type' => 'manual',
                'created_by' => $owner->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('journal_entries')->insert($rows);
    }
    DB::statement('analyze journal_entries');

    $entryIds = DB::table('journal_entries')
        ->where('tenant_id', $tenant->id)
        ->orderBy('id')
        ->pluck('id')
        ->all();

    $lineRows = [];
    foreach ($entryIds as $idx => $entryId) {
        [$debitAccount, $creditAccount, $amount] = $pairs[$idx % 5];
        $lineRows[] = [
            'tenant_id' => $tenant->id,
            'journal_entry_id' => $entryId,
            'line_number' => 1,
            'account_id' => $debitAccount,
            'currency' => 'USD',
            'debit_minor' => $amount,
            'credit_minor' => 0,
            'base_debit_minor' => $amount,
            'base_credit_minor' => 0,
        ];
        $lineRows[] = [
            'tenant_id' => $tenant->id,
            'journal_entry_id' => $entryId,
            'line_number' => 2,
            'account_id' => $creditAccount,
            'currency' => 'USD',
            'debit_minor' => 0,
            'credit_minor' => $amount,
            'base_debit_minor' => 0,
            'base_credit_minor' => $amount,
        ];

        if (count($lineRows) >= 5_000) {
            DB::table('journal_lines')->insert($lineRows);
            $lineRows = [];
        }
    }
    if ($lineRows !== []) {
        DB::table('journal_lines')->insert($lineRows);
    }

    DB::statement('analyze journal_lines');

    DB::statement(<<<'SQL'
        update journal_entries
           set status = 'posted',
               entry_number = row_num,
               posted_at = ?
          from (
              select id, row_number() over (order by id) as row_num
                from journal_entries
               where tenant_id = ?
          ) numbered
         where journal_entries.id = numbered.id
    SQL, [$now, $tenant->id]);

    DB::statement('set constraints all immediate');

    expect(DB::table('journal_lines')->where('tenant_id', $tenant->id)->count())->toBe(100_000);

    $from = CarbonImmutable::parse('2026-07-01');
    $to = CarbonImmutable::parse('2026-07-31');

    $tb = app(TrialBalance::class)->between($from, $to);
    $pnl = app(ProfitAndLoss::class)->between($from, $to);
    $bs = app(BalanceSheet::class)->asOf($to);

    expect($tb['total_net']->isZero())->toBeTrue()
        ->and($tb['total_debit']->equals($tb['total_credit']))->toBeTrue()
        ->and($pnl['net_profit']->equals($bs['current_earnings']))->toBeTrue()
        ->and($bs['total_assets']->equals($bs['total_liabilities_and_equity']))->toBeTrue();

    // Every account in the Trial Balance agrees with its General Ledger closing balance.
    $gl = app(AccountLedger::class);
    foreach ($tb['rows'] as $row) {
        $account = Account::query()->findOrFail($row['account_id']);
        $ledger = $gl->between($account, $from, $to, 1, 1);
        $expected = $row['type']->normalSide()->value === 'debit'
            ? $row['net']->amount
            : -$row['net']->amount;
        expect($ledger['closing']->amount)->toBe($expected);
    }
});
