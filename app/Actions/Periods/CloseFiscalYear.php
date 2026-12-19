<?php

declare(strict_types=1);

namespace App\Actions\Periods;

use App\Actions\Journal\PostJournalEntry;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\SystemAccounts;
use App\Enums\FiscalYearStatus;
use App\Exceptions\FiscalYearClosed;
use App\Exceptions\PeriodNotEnded;
use App\Exceptions\YearEndNotReady;
use App\Models\FiscalYear;
use App\Models\Period;
use App\Support\Actor;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;
use RaviStack\Ledger\Period\PeriodStatus;

/**
 * FR-8.2 year-end close. Posts one entry on the year's last day that brings
 * every income and expense account to zero for the year and puts the net into
 * retained earnings, closes every period still open, marks the year closed
 * and opens the next one if it does not exist yet.
 *
 * Every period row of the year is locked FOR UPDATE first. Postings take a
 * share lock on their period, so nothing can post into the year between
 * summing it and closing it, and the closing entry cannot go stale.
 *
 * The entry is tagged with source type year_end_close so the Profit and Loss
 * can leave it out; the Balance Sheet and Trial Balance include it like any
 * other entry. A closed year cannot be reopened (the fiscal_years_guard and
 * periods_closed_year_guard triggers enforce it).
 */
final readonly class CloseFiscalYear
{
    public const string SOURCE = 'year_end_close';

    public function __construct(
        private PostJournalEntry $post,
        private TransitionPeriod $transition,
        private OpenFiscalYear $openYear,
        private SystemAccounts $systemAccounts,
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    public function execute(FiscalYear $year): FiscalYear
    {
        return DB::transaction(function () use ($year): FiscalYear {
            $locked = FiscalYear::query()->lockForUpdate()->findOrFail($year->id);

            if ($locked->status === FiscalYearStatus::Closed) {
                throw new FiscalYearClosed;
            }

            $earlierOpen = FiscalYear::query()
                ->where('status', FiscalYearStatus::Open)
                ->where('ends_on', '<', $locked->starts_on->format('Y-m-d'))
                ->orderBy('starts_on')
                ->first();

            if ($earlierOpen !== null) {
                throw new YearEndNotReady("Close the fiscal year ending {$earlierOpen->ends_on->format('Y-m-d')} first.");
            }

            // Only once the last day is over, where the tenant is: entries can
            // still be dated on it until then.
            if ($locked->ends_on->gte($this->context->today())) {
                throw new PeriodNotEnded("The fiscal year ends on {$locked->ends_on->format('Y-m-d')}; close it after that day.");
            }

            $periods = Period::query()->where('fiscal_year_id', $locked->id)->orderBy('starts_on')->lockForUpdate()->get();
            $before = $locked->auditSnapshot();
            $entryId = $this->postClosingEntry($locked);

            foreach ($periods as $period) {
                if ($period->status === PeriodStatus::Open) {
                    $this->transition->execute($period, PeriodStatus::Closed);
                }
            }

            $locked->forceFill([
                'status' => FiscalYearStatus::Closed,
                'closing_entry_id' => $entryId,
                'closed_at' => CarbonImmutable::now(),
                'closed_by' => Actor::id(),
            ])->save();

            $this->audit->record(AuditEvent::Closed, $locked, $before, $locked->auditSnapshot());

            $nextStart = $locked->ends_on->addDay();

            if (! FiscalYear::query()->where('starts_on', $nextStart->format('Y-m-d'))->exists()) {
                $this->openYear->execute($nextStart->year);
            }

            return $locked;
        });
    }

    /**
     * Posted through the normal path, so a closed or locked last period
     * refuses it with period_not_open like any other posting (§3.3).
     */
    private function postClosingEntry(FiscalYear $year): ?int
    {
        $nets = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.tenant_id', $this->context->id())
            ->where('e.status', 'posted')
            ->whereIn('a.type', [AccountType::Income->value, AccountType::Expense->value])
            ->whereBetween('e.entry_date', [$year->starts_on->format('Y-m-d'), $year->ends_on->format('Y-m-d')])
            ->groupBy('a.id', 'a.code')
            ->havingRaw('sum(l.base_debit_minor - l.base_credit_minor) <> 0')
            ->orderBy('a.code')
            ->get(['a.id', DB::raw('sum(l.base_debit_minor - l.base_credit_minor) as net')]);

        if ($nets->isEmpty()) {
            return null;
        }

        $base = new Currency($this->context->tenant()->base_currency);
        $builder = (new JournalEntryBuilder(
            $base,
            $year->ends_on->toDateTimeImmutable(),
            "Year-end close {$year->starts_on->format('Y-m-d')} – {$year->ends_on->format('Y-m-d')}",
        ))->source(new SourceRef(self::SOURCE, $year->id));

        // Each account's net is debit-positive; post its opposite to zero it.
        $total = 0;
        foreach ($nets as $row) {
            $net = (int) $row->net;
            $total += $net;
            $amount = Money::of(abs($net), $base);
            if ($net > 0) {
                $builder->credit((int) $row->id, $amount, null, 'Year-end close');
            } else {
                $builder->debit((int) $row->id, $amount, null, 'Year-end close');
            }
        }

        // $total < 0: income exceeded expenses, a profit credited to equity.
        if ($total !== 0) {
            $retained = $this->systemAccounts->id(SystemAccounts::RETAINED_EARNINGS);
            $amount = Money::of(abs($total), $base);

            if ($total < 0) {
                $builder->credit($retained, $amount, null, 'Profit for the year');
            } else {
                $builder->debit($retained, $amount, null, 'Loss for the year');
            }
        }

        return $this->post->execute($builder->build())->id;
    }
}
