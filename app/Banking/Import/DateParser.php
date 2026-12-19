<?php

declare(strict_types=1);

namespace App\Banking\Import;

use DateTimeImmutable;

/**
 * Strict date reading: the whole cell must match the format and the date
 * must exist, so 31/02/2026 is an error rather than 3 March.
 */
final class DateParser
{
    public static function parse(string $input, string $format): ?string
    {
        $text = trim($input);
        if ($text === '') {
            return null;
        }

        // A time after the date ("2026-03-01 00:00:00") is common; drop it.
        $text = (string) preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:?\d{2})?$/', '', $text);

        $date = DateTimeImmutable::createFromFormat('!'.$format, $text);
        $errors = DateTimeImmutable::getLastErrors();

        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        $year = (int) $date->format('Y');

        return $year < 1900 || $year > 2200 ? null : $date->format('Y-m-d');
    }
}
