<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Period;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * An inclusive range of calendar dates.
 */
final readonly class DateRange
{
    public function __construct(
        public DateTimeImmutable $startsOn,
        public DateTimeImmutable $endsOn,
    ) {
        if ($endsOn < $startsOn) {
            throw new InvalidArgumentException('A date range cannot end before it starts.');
        }
    }

    public function contains(DateTimeImmutable $date): bool
    {
        $day = $date->format('Y-m-d');

        return $day >= $this->startsOn->format('Y-m-d') && $day <= $this->endsOn->format('Y-m-d');
    }
}
