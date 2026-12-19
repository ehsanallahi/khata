<?php

declare(strict_types=1);

namespace App\Banking\Matching;

/** One ranked way to clear a statement line: one journal line or several. */
final readonly class Suggestion
{
    /**
     * @param  list<int>  $journalLineIds  ascending
     * @param  int  $score  0..10000 (basis points)
     */
    public function __construct(
        public array $journalLineIds,
        public int $score,
    ) {}

    public function confidence(): string
    {
        return MatchRanker::confidence($this->score);
    }
}
