<?php

declare(strict_types=1);

namespace App\Actions\Periods;

use App\Actions\Journal\PostJournalEntry;
use App\Actions\Journal\ReverseJournalEntry;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\ExchangeRates;
use App\Documents\SystemAccounts;
use App\Exceptions\PeriodNotEnded;
use App\Exceptions\RevaluationExists;
use App\Models\JournalEntry as JournalEntryModel;
use App\Models\Period;
use App\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * §3 Multi-currency: unrealised revaluation at period end.
 *
 * Every foreign-currency amount still open on a receivable or payable at the
 * period's last day is re-measured at the latest rate on or before that day:
 * open invoices and bills, and unapplied payments and credit notes (credit
 * the party holds). The difference from the base value it is carried at goes
 * to the control account against Unrealised FX gain/loss, in one entry on the
 * last day, and a reversing entry is posted on the first day of the next
 * period. Realised FX on later settlement is then worked out against the
 * original rates as if the revaluation never happened, which is the point.
 *
 * What counts as open is the allocations dated on or before the period end
 * that are active when this runs. A period is revalued once; running it again
 * is refused rather than doubling the adjustment.
 *
 * Not revalued: bank accounts restricted to a foreign currency. A ledger line
 * on such an account must be in that currency with a base amount matching its
 * rate, so a base-only adjustment cannot be expressed there.
 */
final readonly class RevalueForeignBalances
{
    public const string SOURCE = 'fx_revaluation';

    public function __construct(
        private PostJournalEntry $post,
        private ReverseJournalEntry $reverse,
        private OpenFiscalYear $openYear,
        private ExchangeRates $rates,
        private SystemAccounts $systemAccounts,
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    /**
     * @return array{entry: JournalEntryModel, reversal: JournalEntryModel}|null null when nothing needed revaluing
     */
    public function execute(Period $period): ?array
    {
        return DB::transaction(function () use ($period): ?array {
            $locked = Period::query()->lockForUpdate()->findOrFail($period->id);

            $done = JournalEntryModel::query()
                ->where('source_type', self::SOURCE)
                ->where('source_id', $locked->id)
                ->exists();

            if ($done) {
                throw new RevaluationExists;
            }

            if ($locked->ends_on->gt($this->context->today())) {
                throw new PeriodNotEnded("The period ends on {$locked->ends_on->format('Y-m-d')}; revalue it on or after that day.");
            }

            $asOf = $locked->ends_on->format('Y-m-d');
            $base = new Currency($this->context->tenant()->base_currency);
            $adjustments = $this->adjustments($asOf, $base);

            if ($adjustments === []) {
                return null;
            }

            $builder = (new JournalEntryBuilder(
                $base,
                $locked->ends_on->toDateTimeImmutable(),
                "Unrealised FX revaluation at {$asOf}",
            ))->source(new SourceRef(self::SOURCE, $locked->id));

            // Each adjustment is debit-positive on its control account.
            $total = 0;
            foreach ($adjustments as $accountId => $adjustment) {
                $total += $adjustment;
                $amount = Money::of(abs($adjustment), $base);
                if ($adjustment > 0) {
                    $builder->debit($accountId, $amount, null, 'Revalued at period-end rate');
                } else {
                    $builder->credit($accountId, $amount, null, 'Revalued at period-end rate');
                }
            }

            if ($total !== 0) {
                $unrealised = $this->systemAccounts->id(SystemAccounts::FX_UNREALISED);
                $amount = Money::of(abs($total), $base);
                if ($total > 0) {
                    $builder->credit($unrealised, $amount, null, 'Unrealised FX gain');
                } else {
                    $builder->debit($unrealised, $amount, null, 'Unrealised FX loss');
                }
            }

            $entry = $this->post->execute($builder->build());
            $nextDay = $locked->ends_on->addDay();
            $this->ensurePeriodFor($nextDay->format('Y-m-d'), $nextDay->year);

            $reversal = $this->reverse->execute(
                $entry,
                $nextDay->toDateTimeImmutable(),
                "Reversal of unrealised FX revaluation at {$asOf}",
            );

            $this->audit->record(AuditEvent::Revalued, $locked, null, [
                ...$locked->auditSnapshot(),
                'entry_id' => $entry->id,
                'reversal_entry_id' => $reversal->id,
            ]);

            return ['entry' => $entry, 'reversal' => $reversal];
        });
    }

    /**
     * Revaluing the last month of a year needs the next year's first period
     * for the reversal; open that year if it does not exist yet.
     */
    private function ensurePeriodFor(string $date, int $calendarYear): void
    {
        if (! Period::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->exists()) {
            // $date is the day after the last period, so it starts the next fiscal year.
            $this->openYear->execute($calendarYear);
        }
    }

    /**
     * Net debit adjustment per control account, zeros dropped.
     *
     * @return array<int, int>
     */
    private function adjustments(string $asOf, Currency $base): array
    {
        $adjustments = [];

        foreach ($this->openPositions($asOf, $base->code) as $row) {
            $rate = $this->rates->resolve($row['currency'], new DateTimeImmutable($asOf));
            $revalued = $rate->convert(Money::of($row['open_minor'], $row['currency']), $base)->amount;
            $difference = $revalued - $row['carrying_base'];

            // Receivables and vendor prepayments are debit balances: a higher
            // base value is a debit. Payables and customer credits are credit
            // balances: a higher base value is a credit.
            $signed = $row['debit_balance'] ? $difference : -$difference;
            $account = $row['control_account_id'];
            $adjustments[$account] = ($adjustments[$account] ?? 0) + $signed;
        }

        ksort($adjustments);

        return array_filter($adjustments, static fn (int $value): bool => $value !== 0);
    }

    /**
     * One row per foreign document with something still open at $asOf: the
     * open foreign amount, and the base value that amount is carried at.
     *
     * @return list<array{control_account_id: int, currency: string, open_minor: int, carrying_base: int, debit_balance: bool}>
     */
    private function openPositions(string $asOf, string $base): array
    {
        $tenant = $this->context->id();
        $allocated = static fn (string $column, string $baseColumn): string => <<<SQL
            left join (
                select {$column} as document_id, sum(amount_minor) as amount, sum({$baseColumn}) as base
                from allocations
                where tenant_id = :tenant_{$column} and {$column} is not null
                  and reversed_at is null and allocation_date <= :as_of_{$column}
                group by {$column}
            ) a on a.document_id = d.id
            SQL;

        $sql = <<<SQL
            select * from (
                select d.control_account_id, d.currency, true as debit_balance,
                       d.total_minor - coalesce(a.amount, 0) as open_minor,
                       d.base_total_minor - coalesce(a.base, 0) as carrying_base
                from invoices d {$allocated('invoice_id', 'target_base_minor')}
                where d.tenant_id = :tenant_i and d.status = 'issued' and d.issue_date <= :as_of_i and d.currency <> :base_i

                union all
                select d.control_account_id, d.currency, false,
                       d.total_minor - coalesce(a.amount, 0),
                       d.base_total_minor - coalesce(a.base, 0)
                from bills d {$allocated('bill_id', 'target_base_minor')}
                where d.tenant_id = :tenant_b and d.status = 'approved' and d.bill_date <= :as_of_b and d.currency <> :base_b

                union all
                select d.control_account_id, d.currency, false,
                       d.total_minor - coalesce(a.amount, 0),
                       d.base_total_minor - coalesce(a.base, 0)
                from credit_notes d {$allocated('credit_note_id', 'source_base_minor')}
                where d.tenant_id = :tenant_c and d.status = 'issued' and d.issue_date <= :as_of_c and d.currency <> :base_c

                union all
                select d.control_account_id, d.currency, d.direction = 'made',
                       d.amount_minor - coalesce(a.amount, 0),
                       d.base_amount_minor - coalesce(a.base, 0)
                from payments d {$allocated('payment_id', 'source_base_minor')}
                where d.tenant_id = :tenant_p and d.status = 'posted' and d.payment_date <= :as_of_p and d.currency <> :base_p
            ) positions
            where open_minor <> 0
            order by control_account_id, currency
            SQL;

        $bindings = [];
        foreach (['invoice_id', 'bill_id', 'credit_note_id', 'payment_id', 'i', 'b', 'c', 'p'] as $suffix) {
            $bindings["tenant_{$suffix}"] = $tenant;
            $bindings["as_of_{$suffix}"] = $asOf;
        }
        foreach (['i', 'b', 'c', 'p'] as $suffix) {
            $bindings["base_{$suffix}"] = $base;
        }

        $positions = [];
        foreach (DB::select($sql, $bindings) as $row) {
            $row = (array) $row;
            $positions[] = [
                'control_account_id' => (int) $row['control_account_id'],
                'currency' => (string) $row['currency'],
                'open_minor' => (int) $row['open_minor'],
                'carrying_base' => (int) $row['carrying_base'],
                'debit_balance' => (bool) $row['debit_balance'],
            ];
        }

        return $positions;
    }
}
