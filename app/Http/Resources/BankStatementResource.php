<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Http\Resources\Concerns\PresentsBanking;
use App\Models\BankStatement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects bankAccount loaded.
 *
 * @property-read BankStatement $resource
 */
final class BankStatementResource extends JsonApiResource
{
    use PresentsBanking;

    public function toType(Request $request): string
    {
        return 'bank-statements';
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
        $statement = $this->resource;
        $currency = $statement->bankAccount->currency;

        return [
            'bank_account_id' => $statement->bank_account_id,
            'filename' => $statement->filename,
            'imported_at' => $statement->imported_at->toIso8601String(),
            'period_start' => $statement->period_start->format('Y-m-d'),
            'period_end' => $statement->period_end->format('Y-m-d'),
            'closing_balance' => $statement->closing_balance_minor === null ? null : self::money($statement->closing_balance_minor, $currency),
            'line_count' => $statement->line_count,
            'skipped_count' => $statement->skipped_count,
        ];
    }
}
