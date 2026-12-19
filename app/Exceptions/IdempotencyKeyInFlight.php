<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * The first request with this key has not finished. Retry shortly; the
 * replay will return its response.
 */
final class IdempotencyKeyInFlight extends DomainRuleViolation
{
    public function __construct(string $message = 'A request with this Idempotency-Key is still being processed.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'idempotency_key_in_flight';
    }

    public function status(): int
    {
        return 409;
    }
}
