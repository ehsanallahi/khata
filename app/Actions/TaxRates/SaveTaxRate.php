<?php

declare(strict_types=1);

namespace App\Actions\TaxRates;

use App\Actions\Records\SaveRecord;
use App\Models\TaxRate;

/**
 * Create or update a tax rate. Changing the percentage affects drafts
 * written afterwards only: every document line keeps the rate it was
 * written with.
 */
final readonly class SaveTaxRate
{
    public function __construct(private SaveRecord $save) {}

    /**
     * @param  array{name?: string, rate?: string, collected_account_id?: int|null, paid_account_id?: int|null, effective_from?: string|null, is_archived?: bool}  $attributes
     */
    public function execute(?TaxRate $taxRate, array $attributes): TaxRate
    {
        return $this->save->execute($taxRate ?? new TaxRate, $attributes);
    }
}
