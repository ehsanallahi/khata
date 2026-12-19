<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * FR-6.6, FR-6.7. Open while the user works; finalised when the difference
 * is zero. Unlocking returns a finalised reconciliation to open.
 */
enum ReconciliationStatus: string
{
    case Open = 'open';
    case Finalised = 'finalised';
}
