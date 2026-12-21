<?php

declare(strict_types=1);

namespace App\Exceptions;

final class DemoPasswordLocked extends DomainRuleViolation
{
    public function __construct(string $message = 'Passwords cannot be changed in the public demo.')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'demo_password_locked';
    }
}
