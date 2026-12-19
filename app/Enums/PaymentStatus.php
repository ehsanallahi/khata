<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Draft exists only inside the transaction that posts a payment: the row is
 * written before its journal entry, as journal entries are.
 */
enum PaymentStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Reversed = 'reversed';
}
