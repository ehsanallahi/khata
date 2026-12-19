<?php

declare(strict_types=1);

namespace App\Enums;

/** The statement line text a bank rule reads (FR-6.5). */
enum BankRuleField: string
{
    case Description = 'description';
    case Reference = 'reference';
}
