<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Period;

use RaviStack\Ledger\Exceptions\InvalidPeriodTransition;

/**
 * Open accepts postings. Closed blocks them and can be reopened by an
 * administrator. Locked blocks them permanently (SRS §3 invariant 3).
 */
enum PeriodStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
    case Locked = 'locked';

    public function acceptsPostings(): bool
    {
        return $this === self::Open;
    }

    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::Open => $to === self::Closed || $to === self::Locked,
            self::Closed => $to === self::Open || $to === self::Locked,
            self::Locked => false,
        };
    }

    /**
     * @throws InvalidPeriodTransition
     */
    public function assertCanTransitionTo(self $to): void
    {
        if (! $this->canTransitionTo($to)) {
            throw new InvalidPeriodTransition($this, $to);
        }
    }
}
