<?php

declare(strict_types=1);

namespace App\Tenancy\Exceptions;

use App\Exceptions\DomainRuleViolation;

/**
 * The session has no tenant, or names one the user no longer belongs to.
 */
final class NoActiveTenant extends DomainRuleViolation
{
    public function __construct()
    {
        parent::__construct('Select an organisation to continue.');
    }

    public function errorCode(): string
    {
        return 'no_active_tenant';
    }

    public function status(): int
    {
        return 403;
    }
}
