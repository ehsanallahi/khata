<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ledger\RebuildAccountBalances;
use App\Ledger\BalanceRebuilder;
use Illuminate\Console\Command;

/**
 * FR-9.3: compare account_period_balances with the journal. Drift is a
 * failure (exit code 1), never silently fixed; --rebuild is an explicit,
 * separate decision.
 */
final class CheckAccountBalances extends Command
{
    protected $signature = 'ledger:balances
        {--tenant= : Only this tenant id}
        {--rebuild : Replace the cached balances with values recomputed from the journal}';

    protected $description = 'Check (or rebuild) the account_period_balances cache against the journal';

    public function handle(BalanceRebuilder $rebuilder, RebuildAccountBalances $rebuild): int
    {
        $tenantId = $this->option('tenant') === null ? null : (int) $this->option('tenant');

        if ($this->option('rebuild') === true) {
            $rows = $rebuild->execute($tenantId);
            $this->info("Rebuilt account_period_balances: {$rows} rows written from the journal.");

            return self::SUCCESS;
        }

        $drift = $rebuilder->drift($tenantId);

        if ($drift === []) {
            $this->info('account_period_balances matches the journal.');

            return self::SUCCESS;
        }

        $this->error(sprintf('account_period_balances has drifted from the journal in %d row(s).', count($drift)));
        $this->table(
            ['tenant', 'account', 'period', 'journal says', 'cache says'],
            array_map(static fn (object $row): array => [
                $row->tenant_id, $row->account_id, $row->period_id,
                $row->expected_closing ?? '—', $row->stored_closing ?? '—',
            ], $drift),
        );
        $this->line('Investigate before running ledger:balances --rebuild.');

        return self::FAILURE;
    }
}
