<?php

declare(strict_types=1);

namespace App\Actions\Banking;

use App\Actions\Records\DeleteRecord;
use App\Exceptions\InvalidMatch;
use App\Models\BankRule;

/**
 * Delete a bank rule. Entries it proposed keep their source ("bank_rule:id")
 * as history; nothing references the rule row.
 */
final readonly class DeleteBankRule
{
    public function __construct(private DeleteRecord $delete) {}

    public function execute(BankRule $rule): void
    {
        $this->delete->execute($rule, new InvalidMatch('The bank rule is in use.'));
    }
}
