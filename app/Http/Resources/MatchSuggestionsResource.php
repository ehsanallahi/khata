<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Banking\Matching\Suggestion;
use App\Http\Resources\Concerns\PresentsBanking;
use App\Models\BankStatementLine;
use App\Models\JournalLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Collection;

/**
 * GET /bank-statement-lines/{id}/suggestions (FR-6.3).
 *
 * @property-read array{line: BankStatementLine, currency: string, suggestions: list<Suggestion>, journal_lines: Collection<int, JournalLine>} $resource
 */
final class MatchSuggestionsResource extends JsonApiResource
{
    use PresentsBanking;

    public function toType(Request $request): string
    {
        return 'match-suggestions';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource['line']->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $currency = $this->resource['currency'];
        $journalLines = $this->resource['journal_lines'];

        return [
            'suggestions' => array_map(static fn (Suggestion $s): array => [
                'journal_line_ids' => $s->journalLineIds,
                'score' => $s->score,
                'confidence' => $s->confidence(),
                'lines' => array_values(array_filter(array_map(
                    static function (int $id) use ($journalLines, $currency): ?array {
                        $line = $journalLines->get($id);

                        return $line === null ? null : self::journalLine($line, $currency);
                    },
                    $s->journalLineIds,
                ))),
            ], $this->resource['suggestions']),
        ];
    }
}
