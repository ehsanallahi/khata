<?php

declare(strict_types=1);

namespace App\Reports;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * FR-7.4: Aged receivables and aged payables as at any date, in base currency,
 * bucketed into current, 1-30, 31-60, 61-90 and over-90 days overdue.
 * Unallocated payments and credit notes reduce the party's current bucket so
 * the grand total reconciles to the AR/AP control account.
 */
final readonly class AgedReport
{
    public function __construct(private TenantContext $context) {}

    /**
     * @param  'receivables'|'payables'  $kind
     * @return array{
     *     kind: 'receivables'|'payables',
     *     as_of: string,
     *     parties: list<array{
     *         party_id: int,
     *         name: string,
     *         current: Money,
     *         days_1_30: Money,
     *         days_31_60: Money,
     *         days_61_90: Money,
     *         over_90: Money,
     *         total: Money
     *     }>,
     *     totals: array{
     *         current: Money,
     *         days_1_30: Money,
     *         days_31_60: Money,
     *         days_61_90: Money,
     *         over_90: Money,
     *         total: Money
     *     }
     * }
     */
    public function asOf(string $kind, DateTimeInterface $asOf): array
    {
        $currency = new Currency($this->context->tenant()->base_currency);
        $asOfDate = CarbonImmutable::instance($asOf)->format('Y-m-d');
        $asOfDay = CarbonImmutable::parse($asOfDate);
        $tenantId = $this->context->id();

        $isReceivables = $kind === 'receivables';
        $docTable = $isReceivables ? 'invoices' : 'bills';
        $docKey = $isReceivables ? 'invoice_id' : 'bill_id';
        $partyTable = $isReceivables ? 'customers' : 'vendors';
        $partyKey = $isReceivables ? 'customer_id' : 'vendor_id';
        $dateCol = $isReceivables ? 'issue_date' : 'bill_date';
        $postedStatus = $isReceivables ? 'issued' : 'approved';
        $direction = $isReceivables ? 'received' : 'made';

        /** @var array<int, array{name: string, current: int, days_1_30: int, days_31_60: int, days_61_90: int, over_90: int}> $byParty */
        $byParty = [];
        $add = static function (array &$map, int $partyId, string $name, string $bucket, int $delta): void {
            if (! isset($map[$partyId])) {
                $map[$partyId] = [
                    'name' => $name,
                    'current' => 0,
                    'days_1_30' => 0,
                    'days_31_60' => 0,
                    'days_61_90' => 0,
                    'over_90' => 0,
                ];
            }
            $map[$partyId][$bucket] += $delta;
        };

        $docs = DB::table("{$docTable} as d")
            ->join("{$partyTable} as p", 'p.id', '=', "d.{$partyKey}")
            ->leftJoinSub(
                DB::table('allocations')
                    ->selectRaw("{$docKey} as doc_id, sum(target_base_minor) as allocated_base")
                    ->where('tenant_id', $tenantId)
                    ->whereNull('reversed_at')
                    ->whereNotNull($docKey)
                    ->where('allocation_date', '<=', $asOfDate)
                    ->groupBy($docKey),
                'a',
                'a.doc_id',
                '=',
                'd.id',
            )
            ->where('d.tenant_id', $tenantId)
            ->where('d.status', $postedStatus)
            ->where("d.{$dateCol}", '<=', $asOfDate)
            ->get([
                "d.{$partyKey} as party_id",
                'p.name as party_name',
                'd.due_date',
                DB::raw('(d.base_total_minor - coalesce(a.allocated_base, 0)) as open_base'),
            ]);

        foreach ($docs as $doc) {
            $open = (int) $doc->open_base;
            if ($open === 0) {
                continue;
            }

            $partyId = (int) $doc->party_id;

            $due = CarbonImmutable::parse((string) $doc->due_date);
            $daysOverdue = (int) $due->diffInDays($asOfDay, false);

            $bucket = match (true) {
                $daysOverdue <= 0 => 'current',
                $daysOverdue <= 30 => 'days_1_30',
                $daysOverdue <= 60 => 'days_31_60',
                $daysOverdue <= 90 => 'days_61_90',
                default => 'over_90',
            };

            $add($byParty, $partyId, (string) $doc->party_name, $bucket, $open);
        }

        // Unallocated payments reduce the party's current bucket.
        $payments = DB::table('payments as pay')
            ->join("{$partyTable} as p", 'p.id', '=', "pay.{$partyKey}")
            ->leftJoinSub(
                DB::table('allocations')
                    ->selectRaw('payment_id, sum(source_base_minor) as allocated_base')
                    ->where('tenant_id', $tenantId)
                    ->whereNull('reversed_at')
                    ->whereNotNull('payment_id')
                    ->where('allocation_date', '<=', $asOfDate)
                    ->groupBy('payment_id'),
                'a',
                'a.payment_id',
                '=',
                'pay.id',
            )
            ->where('pay.tenant_id', $tenantId)
            ->where('pay.direction', $direction)
            ->where('pay.status', 'posted')
            ->where('pay.payment_date', '<=', $asOfDate)
            ->get([
                "pay.{$partyKey} as party_id",
                'p.name as party_name',
                DB::raw('(pay.base_amount_minor - coalesce(a.allocated_base, 0)) as unallocated_base'),
            ]);

        foreach ($payments as $pay) {
            $unallocated = (int) $pay->unallocated_base;
            if ($unallocated === 0) {
                continue;
            }
            $add($byParty, (int) $pay->party_id, (string) $pay->party_name, 'current', -$unallocated);
        }

        if ($isReceivables) {
            $credits = DB::table('credit_notes as c')
                ->join('customers as p', 'p.id', '=', 'c.customer_id')
                ->leftJoinSub(
                    DB::table('allocations')
                        ->selectRaw('credit_note_id, sum(source_base_minor) as allocated_base')
                        ->where('tenant_id', $tenantId)
                        ->whereNull('reversed_at')
                        ->whereNotNull('credit_note_id')
                        ->where('allocation_date', '<=', $asOfDate)
                        ->groupBy('credit_note_id'),
                    'a',
                    'a.credit_note_id',
                    '=',
                    'c.id',
                )
                ->where('c.tenant_id', $tenantId)
                ->where('c.status', 'issued')
                ->where('c.issue_date', '<=', $asOfDate)
                ->get([
                    'c.customer_id as party_id',
                    'p.name as party_name',
                    DB::raw('(c.base_total_minor - coalesce(a.allocated_base, 0)) as unallocated_base'),
                ]);

            foreach ($credits as $credit) {
                $unallocated = (int) $credit->unallocated_base;
                if ($unallocated === 0) {
                    continue;
                }
                $add($byParty, (int) $credit->party_id, (string) $credit->party_name, 'current', -$unallocated);
            }
        }

        uasort($byParty, static fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        $totals = ['current' => 0, 'days_1_30' => 0, 'days_31_60' => 0, 'days_61_90' => 0, 'over_90' => 0, 'total' => 0];
        $parties = [];

        foreach ($byParty as $partyId => $b) {
            $total = $b['current'] + $b['days_1_30'] + $b['days_31_60'] + $b['days_61_90'] + $b['over_90'];
            if ($total === 0 && $b['current'] === 0 && $b['days_1_30'] === 0 && $b['days_31_60'] === 0 && $b['days_61_90'] === 0 && $b['over_90'] === 0) {
                continue;
            }
            foreach (['current', 'days_1_30', 'days_31_60', 'days_61_90', 'over_90'] as $key) {
                $totals[$key] += $b[$key];
            }
            $totals['total'] += $total;

            $parties[] = [
                'party_id' => $partyId,
                'name' => $b['name'],
                'current' => Money::of($b['current'], $currency),
                'days_1_30' => Money::of($b['days_1_30'], $currency),
                'days_31_60' => Money::of($b['days_31_60'], $currency),
                'days_61_90' => Money::of($b['days_61_90'], $currency),
                'over_90' => Money::of($b['over_90'], $currency),
                'total' => Money::of($total, $currency),
            ];
        }

        return [
            'kind' => $kind,
            'as_of' => $asOfDate,
            'parties' => $parties,
            'totals' => [
                'current' => Money::of($totals['current'], $currency),
                'days_1_30' => Money::of($totals['days_1_30'], $currency),
                'days_31_60' => Money::of($totals['days_31_60'], $currency),
                'days_61_90' => Money::of($totals['days_61_90'], $currency),
                'over_90' => Money::of($totals['over_90'], $currency),
                'total' => Money::of($totals['total'], $currency),
            ],
        ];
    }
}
