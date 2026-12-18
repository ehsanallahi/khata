<?php

declare(strict_types=1);

namespace App\Tenancy\Exceptions;

use App\Exceptions\DomainRuleViolation;

final class NotATenantMember extends DomainRuleViolation
{
    public function __construct()
    {
        parent::__construct('You are not a member of that organisation.');
    }

    public function errorCode(): string
    {
        return 'not_a_tenant_member';
    }

    public function status(): int
    {
        return 403;
    }
}
