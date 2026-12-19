<?php

declare(strict_types=1);

namespace App\Banking\Matching;

use DateTimeImmutable;

/**
 * Ranks the journal lines that could clear a statement line (FR-6.3), by
 * amount equality, date proximity and description similarity.
 *
 * Deterministic and integer-only, so the SPA's port
 * (resources/js/features/banking/ranker.ts) gives the same order and the
 * same scores. Both are tested against ranker.cases.json; change one and
 * the other, and regenerate the fixture.
 *
 * Eligible: same sign as the statement line, dated from 60 days before it
 * to 14 days after (a payment is usually recorded before the bank clears
 * it). Amounts must match exactly; there is no tolerance.
 *
 *   date score  10000 on the same day, falling linearly to 0 at 14 days
 *   text score  shared tokens / tokens in the shorter text (overlap
 *               coefficient), 0 when either text has no tokens
 *
 *   one line    5000 + (3·date + 2·text) / 10        up to 10000
 *   two lines   4000 + (3·avg date + 2·avg text) / 10  up to 9000
 *   three lines 3500 + (3·avg date + 2·avg text) / 10  up to 8500
 *
 * Combinations (many-to-one) are searched among the 30 eligible lines
 * nearest in date whose amount is smaller than the statement line's, two and
 * three at a time, with an exact sum. That bound keeps the search to at most
 * 4,495 sums whatever the size of the ledger.
 *
 * Ties break on fewer lines, then fewer total days apart, then lower ids.
 */
final class MatchRanker
{
    public const int DAYS_BEFORE = 60;

    public const int DAYS_AFTER = 14;

    public const int DATE_WINDOW = 14;

    public const int POOL = 30;

    public const int LIMIT = 10;

    /**
     * @param  list<Candidate>  $candidates
     * @return list<Suggestion>
     */
    public static function rank(string $date, int $amount, string $text, array $candidates, int $limit = self::LIMIT): array
    {
        $lineTokens = Tokenizer::tokens($text);
        $lineDay = self::day($date);

        /** @var list<array{c: Candidate, days: int, date: int, text: int}> $eligible */
        $eligible = [];
        foreach ($candidates as $candidate) {
            $offset = self::day($candidate->date) - $lineDay;
            if ($amount === 0 || ($candidate->amount > 0) !== ($amount > 0) || $candidate->amount === 0
                || $offset < -self::DAYS_BEFORE || $offset > self::DAYS_AFTER) {
                continue;
            }
            $days = abs($offset);
            $eligible[] = [
                'c' => $candidate,
                'days' => $days,
                'date' => self::dateScore($days),
                'text' => Tokenizer::overlap($lineTokens, Tokenizer::tokens($candidate->text)),
            ];
        }

        /** @var list<array{ids: list<int>, score: int, days: int}> $found */
        $found = [];

        foreach ($eligible as $e) {
            if ($e['c']->amount === $amount) {
                $found[] = ['ids' => [$e['c']->id], 'score' => 5000 + intdiv(3 * $e['date'] + 2 * $e['text'], 10), 'days' => $e['days']];
            }
        }

        $pool = array_values(array_filter($eligible, static fn (array $e): bool => abs($e['c']->amount) < abs($amount)));
        usort($pool, static fn (array $a, array $b): int => [$a['days'], $a['c']->id] <=> [$b['days'], $b['c']->id]);
        $pool = array_slice($pool, 0, self::POOL);
        $n = count($pool);

        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                $pair = $pool[$i]['c']->amount + $pool[$j]['c']->amount;
                if ($pair === $amount) {
                    $found[] = self::combination([$pool[$i], $pool[$j]], 4000);
                }
                for ($k = $j + 1; $k < $n; $k++) {
                    if ($pair + $pool[$k]['c']->amount === $amount) {
                        $found[] = self::combination([$pool[$i], $pool[$j], $pool[$k]], 3500);
                    }
                }
            }
        }

        usort($found, static fn (array $a, array $b): int => [$b['score'], count($a['ids']), $a['days'], $a['ids']]
            <=> [$a['score'], count($b['ids']), $b['days'], $b['ids']]);

        return array_map(
            static fn (array $f): Suggestion => new Suggestion($f['ids'], $f['score']),
            array_slice($found, 0, $limit),
        );
    }

    public static function confidence(int $score): string
    {
        return $score >= 8500 ? 'high' : ($score >= 6500 ? 'medium' : 'low');
    }

    public static function dateScore(int $days): int
    {
        return $days >= self::DATE_WINDOW ? 0 : 10000 - intdiv($days * 10000, self::DATE_WINDOW);
    }

    /**
     * @param  list<array{c: Candidate, days: int, date: int, text: int}>  $members
     * @return array{ids: list<int>, score: int, days: int}
     */
    private static function combination(array $members, int $base): array
    {
        $k = count($members);
        $date = intdiv(array_sum(array_column($members, 'date')), $k);
        $text = intdiv(array_sum(array_column($members, 'text')), $k);
        $ids = array_map(static fn (array $m): int => $m['c']->id, $members);
        sort($ids);

        return ['ids' => $ids, 'score' => $base + intdiv(3 * $date + 2 * $text, 10), 'days' => array_sum(array_column($members, 'days'))];
    }

    private static function day(string $ymd): int
    {
        return intdiv((new DateTimeImmutable($ymd.' 00:00:00 UTC'))->getTimestamp(), 86400);
    }
}
