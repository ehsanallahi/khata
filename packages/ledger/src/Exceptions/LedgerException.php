<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

use DomainException;

/**
 * A request broke a ledger rule. Each subclass carries a stable snake_case
 * code that callers can switch on; the message is for humans and may change.
 */
abstract class LedgerException extends DomainException
{
    abstract public function errorCode(): string;
}
