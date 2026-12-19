<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Banking\MatchStatementLine;
use App\Actions\Banking\SetStatementLineExcluded;
use App\Actions\Banking\UnmatchStatementLine;
use App\Banking\LedgerLines;
use App\Banking\Matching\MatchRanker;
use App\Http\Controllers\Controller;
use App\Http\Requests\Banking\MatchRequest;
use App\Http\Resources\BankStatementLineResource;
use App\Http\Resources\MatchSuggestionsResource;
use App\Models\BankStatementLine;
use Illuminate\Support\Facades\Gate;

/**
 * Working one statement line (FR-6.3, FR-6.4): ranked suggestions, match
 * (one, many, or a split), create an entry, unmatch, exclude and include.
 */
final class BankStatementLineController extends Controller
{
    public function suggestions(BankStatementLine $bankStatementLine): MatchSuggestionsResource
    {
        Gate::authorize('view', $bankStatementLine);

        $bank = $bankStatementLine->bankAccount;
        $date = $bankStatementLine->transaction_date;

        $journalLines = LedgerLines::eligible($bank)
            ->whereBetween('je.entry_date', [
                $date->subDays(MatchRanker::DAYS_BEFORE)->format('Y-m-d'),
                $date->addDays(MatchRanker::DAYS_AFTER)->format('Y-m-d'),
            ])
            ->get()
            ->keyBy('id');

        $suggestions = MatchRanker::rank(
            $date->format('Y-m-d'),
            $bankStatementLine->amount_minor,
            trim($bankStatementLine->description.' '.($bankStatementLine->reference ?? '')),
            array_values($journalLines->map(static fn ($line) => LedgerLines::candidate($line))->all()),
        );

        return new MatchSuggestionsResource([
            'line' => $bankStatementLine,
            'currency' => $bank->currency,
            'suggestions' => $suggestions,
            'journal_lines' => $journalLines,
        ]);
    }

    public function match(MatchRequest $request, BankStatementLine $bankStatementLine, MatchStatementLine $match): BankStatementLineResource
    {
        Gate::authorize('post', $bankStatementLine);

        return $this->resource($match->execute($bankStatementLine, $request->journalLineIds(), $request->remainder()));
    }

    public function createEntry(MatchRequest $request, BankStatementLine $bankStatementLine, MatchStatementLine $match): BankStatementLineResource
    {
        Gate::authorize('post', $bankStatementLine);

        return $this->resource($match->execute($bankStatementLine, [], $request->remainder()));
    }

    public function unmatch(BankStatementLine $bankStatementLine, UnmatchStatementLine $unmatch): BankStatementLineResource
    {
        Gate::authorize('post', $bankStatementLine);

        return $this->resource($unmatch->execute($bankStatementLine));
    }

    public function exclude(BankStatementLine $bankStatementLine, SetStatementLineExcluded $set): BankStatementLineResource
    {
        Gate::authorize('post', $bankStatementLine);

        return $this->resource($set->execute($bankStatementLine, true));
    }

    public function include(BankStatementLine $bankStatementLine, SetStatementLineExcluded $set): BankStatementLineResource
    {
        Gate::authorize('post', $bankStatementLine);

        return $this->resource($set->execute($bankStatementLine, false));
    }

    private function resource(BankStatementLine $line): BankStatementLineResource
    {
        return new BankStatementLineResource($line->fresh(['bankAccount', 'activeMatches']) ?? $line);
    }
}
