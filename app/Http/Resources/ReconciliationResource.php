<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Banking\LedgerLines;
use App\Banking\ReconciliationSummary;
use App\Http\Resources\Concerns\PresentsBanking;
use App\Models\BankStatementLine;
use App\Models\Reconciliation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * A reconciliation and its figures. With lines loaded (the finalised
 * report), each line carries the journal lines it cleared against.
 * Expects bankAccount loaded.
 *
 * @property-read Reconciliation $resource
 */
final class ReconciliationResource extends JsonApiResource
{
    use PresentsBanking;

    public function toType(Request $request): string
    {
        return 'reconciliations';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $reconciliation = $this->resource;
        $bank = $reconciliation->bankAccount;
        $currency = $bank->currency;
        $summary = ReconciliationSummary::compute($bank, $reconciliation, $reconciliation->statement_date, $reconciliation->closing_balance_minor);

        $attributes = [
            ...self::summaryOf($reconciliation, $currency),
            'bank_account' => ['id' => $bank->id, 'name' => $bank->name, 'currency' => $currency],
            'cleared' => self::money($summary['cleared'], $currency),
            'difference' => self::money((int) $summary['difference'], $currency),
            'matched' => $summary['matched'],
            'excluded' => $summary['excluded'],
            'unmatched' => $summary['unmatched'],
        ];

        if ($reconciliation->relationLoaded('lines')) {
            $ids = $reconciliation->lines->flatMap(static fn (BankStatementLine $line) => $line->activeMatches->pluck('journal_line_id'))->all();
            $journalLines = LedgerLines::base($bank)->whereIn('journal_lines.id', $ids)->get()->keyBy('id');
            $attributes['lines'] = $reconciliation->lines
                ->map(fn (BankStatementLine $line): array => self::statementLine($line, $currency, $journalLines))
                ->all();
        }

        return $attributes;
    }

    /**
     * @return array<string, mixed>
     */
    public static function summaryOf(Reconciliation $reconciliation, string $currency): array
    {
        return [
            'id' => $reconciliation->id,
            'statement_date' => $reconciliation->statement_date->format('Y-m-d'),
            'opening_balance' => self::money($reconciliation->opening_balance_minor, $currency),
            'closing_balance' => self::money($reconciliation->closing_balance_minor, $currency),
            'status' => $reconciliation->status->value,
            'finalised_at' => $reconciliation->finalised_at?->toIso8601String(),
        ];
    }
}
