<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Banking\LedgerLines;
use App\Http\Resources\Concerns\PresentsBanking;
use App\Models\BankStatementLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * Expects bankAccount and activeMatches loaded.
 *
 * @property-read BankStatementLine $resource
 */
final class BankStatementLineResource extends JsonApiResource
{
    use PresentsBanking;

    public function toType(Request $request): string
    {
        return 'bank-statement-lines';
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
        $line = $this->resource;
        $bank = $line->bankAccount;
        $journalLines = LedgerLines::base($bank)
            ->whereIn('journal_lines.id', $line->activeMatches->pluck('journal_line_id')->all())
            ->get()
            ->keyBy('id');

        return self::statementLine($line, $bank->currency, $journalLines);
    }
}
