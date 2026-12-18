<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * FR-8.4. Owner does everything; accountant posts and reconciles but cannot
 * lock periods or manage users; viewer reads and exports only.
 */
enum TenantRole: string
{
    case Owner = 'owner';
    case Accountant = 'accountant';
    case Viewer = 'viewer';
}
