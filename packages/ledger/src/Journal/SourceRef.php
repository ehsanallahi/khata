<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Journal;

use InvalidArgumentException;

/**
 * What created an entry: "manual", "invoice:41", "bill:12", "bank_rule:3".
 *
 * The ledger stores this but never interprets it; it does not know what an
 * invoice is.
 */
final readonly class SourceRef
{
    public function __construct(
        public string $type,
        public ?int $id = null,
    ) {
        if (preg_match('/^[a-z][a-z_]{0,49}$/', $type) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid source type.', $type));
        }
    }

    public static function manual(): self
    {
        return new self('manual');
    }

    public function __toString(): string
    {
        return $this->id === null ? $this->type : "{$this->type}:{$this->id}";
    }
}
