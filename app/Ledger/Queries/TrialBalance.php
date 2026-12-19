<?php

declare(strict_types=1);

namespace App\Ledger\Queries;

use App\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * Per-account base-currency debits, credits and net from posted lines up to
 * a date, optionally from a date (FR-7.1). With no start date it is the
 * classic trial balance as at $to; with one it shows the period's movements.
 * The net column totals to exactly zero either way, because every posted
 * entry balances. Comparatives are phase 6.
 */
final readonly class TrialBalance
{
    public function __construct(private TenantContext $context) {}

    /**
     * @return array{
     *     rows: list<array{account_id: int, code: string, name: string, type: AccountType, debit: Money, credit: Money, net: Money}>,
     *     total_debit: Money,
     *     total_credit: Money,
     *     total_net: Money
     * }
     */
    public function between(?DateTimeInterface $from, DateTimeInterface $to): array
    {
        $currency = new Currency($this->context->tenant()->base_currency);

        $records = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.tenant_id', $this->context->id())
            ->where('e.status', 'posted')
            ->where('e.entry_date', '<=', $to->format('Y-m-d'))
            ->when($from !== null, fn ($q) => $q->where('e.entry_date', '>=', $from?->format('Y-m-d')))
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type')
            ->orderBy('a.code')
            ->get([
                'a.id', 'a.code', 'a.name', 'a.type',
                DB::raw('sum(l.base_debit_minor) as debit'),
                DB::raw('sum(l.base_credit_minor) as credit'),
            ]);

        $rows = [];
        $debits = Money::zero($currency);
        $credits = Money::zero($currency);

        foreach ($records as $record) {
            $debit = Money::of((int) $record->debit, $currency);
            $credit = Money::of((int) $record->credit, $currency);
            $debits = $debits->add($debit);
            $credits = $credits->add($credit);

            $rows[] = [
                'account_id' => (int) $record->id,
                'code' => (string) $record->code,
                'name' => (string) $record->name,
                'type' => AccountType::from((string) $record->type),
                'debit' => $debit,
                'credit' => $credit,
                'net' => $debit->subtract($credit),
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => $debits,
            'total_credit' => $credits,
            'total_net' => $debits->subtract($credits),
        ];
    }
}
