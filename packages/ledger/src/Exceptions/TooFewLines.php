<?php

declare(strict_types=1);

namespace RaviStack\Ledger\Exceptions;

final class TooFewLines extends LedgerException
{
    public function __construct(int $count)
    {
        parent::__construct(sprintf('A journal entry needs at least two lines; got %d.', $count));
    }

    public function errorCode(): string
    {
        return 'too_few_lines';
    }
}
