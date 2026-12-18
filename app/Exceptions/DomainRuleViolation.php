<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * A request was well-formed but broke a domain rule (SRS §7 conventions).
 *
 * Rendered as `{ "message": ..., "code": ... }`. The code is stable and the
 * SPA switches on it; the message is for humans and may change.
 */
abstract class DomainRuleViolation extends RuntimeException
{
    /**
     * Stable, snake_case identifier, e.g. "period_closed".
     */
    abstract public function errorCode(): string;

    public function status(): int
    {
        return 422;
    }
}
