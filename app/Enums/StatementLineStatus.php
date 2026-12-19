<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * FR-6. Matched means its active matches sum to its amount (checked in the
 * database at commit); excluded means it has no ledger counterpart and is
 * left out of the cleared balance.
 */
enum StatementLineStatus: string
{
    case Unmatched = 'unmatched';
    case Matched = 'matched';
    case Excluded = 'excluded';
}
