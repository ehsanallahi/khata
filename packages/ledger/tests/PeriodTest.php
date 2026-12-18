<?php

declare(strict_types=1);

use RaviStack\Ledger\Exceptions\InvalidPeriodTransition;
use RaviStack\Ledger\Period\FiscalCalendar;
use RaviStack\Ledger\Period\PeriodStatus;

describe('PeriodStatus', function (): void {
    it('accepts postings only when open', function (): void {
        expect(PeriodStatus::Open->acceptsPostings())->toBeTrue()
            ->and(PeriodStatus::Closed->acceptsPostings())->toBeFalse()
            ->and(PeriodStatus::Locked->acceptsPostings())->toBeFalse();
    });

    it('allows close, reopen and lock', function (PeriodStatus $from, PeriodStatus $to): void {
        expect($from->canTransitionTo($to))->toBeTrue();
    })->with([
        [PeriodStatus::Open, PeriodStatus::Closed],
        [PeriodStatus::Closed, PeriodStatus::Open],
        [PeriodStatus::Open, PeriodStatus::Locked],
        [PeriodStatus::Closed, PeriodStatus::Locked],
    ]);

    it('never leaves locked', function (PeriodStatus $to): void {
        PeriodStatus::Locked->assertCanTransitionTo($to);
    })->throws(InvalidPeriodTransition::class)->with([PeriodStatus::Open, PeriodStatus::Closed, PeriodStatus::Locked]);
});

describe('FiscalCalendar', function (): void {
    it('builds twelve contiguous monthly periods from the start month', function (): void {
        $periods = (new FiscalCalendar(7))->periodsOfYearStartingIn(2026);

        expect($periods)->toHaveCount(12)
            ->and($periods[0]->startsOn->format('Y-m-d'))->toBe('2026-07-01')
            ->and($periods[0]->endsOn->format('Y-m-d'))->toBe('2026-07-31')
            ->and($periods[7]->endsOn->format('Y-m-d'))->toBe('2027-02-28')
            ->and($periods[11]->endsOn->format('Y-m-d'))->toBe('2027-06-30');

        for ($i = 1; $i < 12; $i++) {
            expect($periods[$i]->startsOn->format('Y-m-d'))
                ->toBe($periods[$i - 1]->endsOn->modify('+1 day')->format('Y-m-d'));
        }
    });

    it('handles leap years', function (): void {
        $periods = (new FiscalCalendar(1))->periodsOfYearStartingIn(2028);

        expect($periods[1]->endsOn->format('Y-m-d'))->toBe('2028-02-29');
    });

    it('finds the fiscal year containing a date', function (string $date, string $start, string $end): void {
        $year = (new FiscalCalendar(7))->yearContaining(new DateTimeImmutable($date));

        expect($year->startsOn->format('Y-m-d'))->toBe($start)
            ->and($year->endsOn->format('Y-m-d'))->toBe($end);
    })->with([
        ['2026-07-01', '2026-07-01', '2027-06-30'],
        ['2027-06-30', '2026-07-01', '2027-06-30'],
        ['2026-06-30', '2025-07-01', '2026-06-30'],
    ]);

    it('rejects an invalid start month', function (int $month): void {
        new FiscalCalendar($month);
    })->throws(InvalidArgumentException::class)->with([0, 13]);
});
