<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a bank rule compares text (FR-6.5). Case-insensitive. There is no
 * regular expression operator: a user-supplied pattern run against every
 * line is a denial-of-service risk for little gain.
 */
enum BankRuleOperator: string
{
    case Contains = 'contains';
    case StartsWith = 'starts_with';
    case EndsWith = 'ends_with';
    case Equals = 'equals';

    public function matches(string $haystack, string $needle): bool
    {
        $haystack = mb_strtolower(trim($haystack));
        $needle = mb_strtolower(trim($needle));

        return match ($this) {
            self::Contains => str_contains($haystack, $needle),
            self::StartsWith => str_starts_with($haystack, $needle),
            self::EndsWith => str_ends_with($haystack, $needle),
            self::Equals => $haystack === $needle,
        };
    }
}
