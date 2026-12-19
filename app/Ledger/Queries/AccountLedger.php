<?php

declare(strict_types=1);

namespace App\Ledger\Queries;

use App\Models\Account;
use App\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\Side;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * An account's posted lines in a date range with a running balance
 * (SRS §7 GET /accounts/{id}/ledger). The running balance is a window sum
 * over the whole range, computed before pagination, so page 3 starts from
 * where page 2 ended. Ties on a date break by entry number, then line.
 */
final readonly class AccountLedger
{
    public function __construct(private TenantContext $context) {}

    /**
     * @return array{
     *     opening: Money,
     *     closing: Money,
     *     lines: LengthAwarePaginator<int, object{line_id: int, entry_id: int, entry_number: int, entry_date: string, description: string, reference: ?string, memo: ?string, debit: int, credit: int, running: int}>
     * }
     */
    public function between(Account $account, ?DateTimeInterface $from, ?DateTimeInterface $to, int $perPage, int $page): array
    {
        $currency = new Currency($this->context->tenant()->base_currency);
        $sign = $account->type->normalSide() === Side::Debit ? 1 : -1;

        $openingNet = $from === null ? 0 : (int) $this->posted($account)
            ->where('e.entry_date', '<', $from->format('Y-m-d'))
            ->sum(DB::raw('l.base_debit_minor - l.base_credit_minor'));

        $inRange = $this->posted($account)
            ->when($from !== null, fn (Builder $q) => $q->where('e.entry_date', '>=', $from?->format('Y-m-d')))
            ->when($to !== null, fn (Builder $q) => $q->where('e.entry_date', '<=', $to?->format('Y-m-d')));

        $rangeNet = (int) (clone $inRange)->sum(DB::raw('l.base_debit_minor - l.base_credit_minor'));

        $windowed = $inRange->select([
            'l.id as line_id',
            'e.id as entry_id',
            'e.entry_number',
            'e.entry_date',
            'e.description',
            'e.reference',
            'l.memo',
            'l.base_debit_minor as debit',
            'l.base_credit_minor as credit',
            DB::raw('sum(l.base_debit_minor - l.base_credit_minor) over (
                order by e.entry_date, e.entry_number, l.line_number
                rows between unbounded preceding and current row
            ) as running_net'),
            'l.line_number',
        ]);

        /** @var LengthAwarePaginator<int, object{line_id: int, entry_id: int, entry_number: int, entry_date: string, description: string, reference: ?string, memo: ?string, debit: int, credit: int, running: int}> $lines */
        $lines = DB::query()
            ->fromSub($windowed, 'w')
            ->orderBy('entry_date')
            ->orderBy('entry_number')
            ->orderBy('line_number')
            ->paginate($perPage, ['*'], 'page', $page)
            ->through(function (object $row) use ($openingNet, $sign): object {
                /** @var object{line_id: int|string, entry_id: int|string, entry_number: int|string, entry_date: string, description: string, reference: ?string, memo: ?string, debit: int|string, credit: int|string, running_net: int|string} $row */
                return (object) [
                    'line_id' => (int) $row->line_id,
                    'entry_id' => (int) $row->entry_id,
                    'entry_number' => (int) $row->entry_number,
                    'entry_date' => $row->entry_date,
                    'description' => $row->description,
                    'reference' => $row->reference,
                    'memo' => $row->memo,
                    'debit' => (int) $row->debit,
                    'credit' => (int) $row->credit,
                    'running' => $sign * ($openingNet + (int) $row->running_net),
                ];
            });

        return [
            'opening' => Money::of($sign * $openingNet, $currency),
            'closing' => Money::of($sign * ($openingNet + $rangeNet), $currency),
            'lines' => $lines,
        ];
    }

    private function posted(Account $account): Builder
    {
        return DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.tenant_id', $this->context->id())
            ->where('l.account_id', $account->id)
            ->where('e.status', 'posted');
    }
}
