<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Period;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Fiscal years of twelve calendar-month periods. The start month is a tenant
 * setting and need not be January (SRS §3 "Period").
 */
final readonly class FiscalCalendar
{
    public function __construct(public int $startMonth)
    {
        if ($startMonth < 1 || $startMonth > 12) {
            throw new InvalidArgumentException('The fiscal year start month must be between 1 and 12.');
        }
    }

    /**
     * The fiscal year that contains the given date.
     */
    public function yearContaining(DateTimeImmutable $date): DateRange
    {
        $year = (int) $date->format('Y');
        $month = (int) $date->format('n');

        return $this->yearStartingIn($month >= $this->startMonth ? $year : $year - 1);
    }

    /**
     * The fiscal year whose first day falls in the given calendar year.
     */
    public function yearStartingIn(int $calendarYear): DateRange
    {
        $start = self::firstOfMonth($calendarYear, $this->startMonth);

        return new DateRange($start, $start->modify('+1 year -1 day'));
    }

    /**
     * The twelve monthly periods of the fiscal year starting in the given
     * calendar year, in order.
     *
     * @return list<DateRange>
     */
    public function periodsOfYearStartingIn(int $calendarYear): array
    {
        $first = self::firstOfMonth($calendarYear, $this->startMonth);
        $periods = [];

        for ($i = 0; $i < 12; $i++) {
            $start = $first->modify("+{$i} months");
            $periods[] = new DateRange($start, $start->modify('last day of this month'));
        }

        return $periods;
    }

    private static function firstOfMonth(int $year, int $month): DateTimeImmutable
    {
        return new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC'));
    }
}
