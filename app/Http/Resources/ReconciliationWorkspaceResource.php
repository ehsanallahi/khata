<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\PresentsBanking;
use App\Models\BankAccount;
use App\Models\BankRule;
use App\Models\BankStatementLine;
use App\Models\JournalLine;
use App\Models\Reconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Collection;

/**
 * GET /bank-accounts/{id}/reconciliation (FR-6.3 to FR-6.6).
 *
 * @property-read array{
 *     bank: BankAccount,
 *     reconciliation: Reconciliation|null,
 *     statement_date: CarbonImmutable,
 *     summary: array<string, int|null>,
 *     lines: Collection<int, BankStatementLine>,
 *     proposals: array<int, BankRule>,
 *     candidates: Collection<int, JournalLine>,
 *     matched: Collection<int, JournalLine>,
 *     truncated: array{lines: bool, candidates: bool}
 * } $resource
 */
final class ReconciliationWorkspaceResource extends JsonApiResource
{
    use PresentsBanking;

    public function toType(Request $request): string
    {
        return 'reconciliation-workspaces';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource['bank']->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $w = $this->resource;
        $bank = $w['bank'];
        $currency = $bank->currency;
        $statementDate = $w['statement_date']->format('Y-m-d');
        $money = static fn (?int $amount): ?array => $amount === null ? null : self::money($amount, $currency);
        $summary = $w['summary'];

        return [
            'bank_account' => [
                'id' => $bank->id,
                'name' => $bank->name,
                'currency' => $currency,
                'last_reconciled_on' => $bank->last_reconciled_on?->format('Y-m-d'),
            ],
            'reconciliation' => $w['reconciliation'] === null ? null : ReconciliationResource::summaryOf($w['reconciliation'], $currency),
            'statement_date' => $statementDate,
            'summary' => [
                'opening' => $money($summary['opening']),
                'closing' => $money($summary['closing']),
                'cleared' => $money($summary['cleared']),
                'difference' => $money($summary['difference']),
                'statement_total' => $money($summary['statement_total']),
                'statement_difference' => $money($summary['statement_difference']),
                'ledger_balance' => $money($summary['ledger_balance']),
                'unmatched' => $summary['unmatched'],
                'matched' => $summary['matched'],
                'excluded' => $summary['excluded'],
            ],
            'lines' => $w['lines']->map(fn (BankStatementLine $line): array => [
                ...self::statementLine($line, $currency, $w['matched'], $w['proposals'][$line->id] ?? null),
                'in_scope' => $line->transaction_date->format('Y-m-d') <= $statementDate,
            ])->all(),
            'candidates' => $w['candidates']->map(fn (JournalLine $line): array => self::journalLine($line, $currency))->all(),
            'truncated' => $w['truncated'],
        ];
    }
}
