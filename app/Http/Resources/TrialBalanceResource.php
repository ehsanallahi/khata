<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\MoneyFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use RaviStack\Ledger\Account\AccountType;
use RaviStack\Ledger\Money\Money;

/**
 * @property-read array{
 *     from: ?string,
 *     to: string,
 *     rows: list<array{account_id: int, code: string, name: string, type: AccountType, debit: Money, credit: Money, net: Money}>,
 *     total_debit: Money,
 *     total_credit: Money,
 *     total_net: Money
 * } $resource
 */
final class TrialBalanceResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'trial-balances';
    }

    public function toId(Request $request): string
    {
        return ($this->resource['from'] ?? 'start').'..'.$this->resource['to'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $report = $this->resource;

        return [
            'from' => $report['from'],
            'to' => $report['to'],
            'rows' => array_map(fn (array $row): array => [
                'account' => [
                    'id' => $row['account_id'],
                    'code' => $row['code'],
                    'name' => $row['name'],
                    'type' => $row['type']->value,
                ],
                'debit' => MoneyFormatter::toArray($row['debit']),
                'credit' => MoneyFormatter::toArray($row['credit']),
                // Debit-positive: a debit balance is positive, a credit
                // balance negative. The column sums to zero.
                'net' => MoneyFormatter::toArray($row['net']),
            ], $report['rows']),
            'total_debit' => MoneyFormatter::toArray($report['total_debit']),
            'total_credit' => MoneyFormatter::toArray($report['total_credit']),
            'total_net' => MoneyFormatter::toArray($report['total_net']),
        ];
    }
}
