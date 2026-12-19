<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * §7: a key replays its original response only for the same request. The
 * same key with a different method, path or body is a client bug.
 */
final class IdempotencyKeyReused extends DomainRuleViolation
{
    public function __construct(string $message = 'This Idempotency-Key was already used for a different request.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'idempotency_key_reused';
    }
}
