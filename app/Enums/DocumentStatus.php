<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The stored lifecycle of a document. Each type uses draft, its own posted
 * state (invoices and credit notes are issued, bills approved, expenses
 * posted) and void. Paid and partly paid are not stored: they are derived
 * from allocations (FR-3.6).
 */
enum DocumentStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Approved = 'approved';
    case Posted = 'posted';
    case Void = 'void';
}
