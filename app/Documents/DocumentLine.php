<?php

declare(strict_types=1);

namespace App\Documents;

use App\Models\Account;
use App\Models\TaxRate;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line of any document. Concrete line models only name their table.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $line_number
 * @property string $description
 * @property string $quantity
 * @property int $unit_price_minor
 * @property int|null $tax_rate_id
 * @property string|null $tax_rate
 * @property int $line_total_minor
 * @property int $discount_minor
 * @property int $tax_minor
 * @property int $account_id
 */
abstract class DocumentLine extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    /** The amount the line posts to its account: its total less its discount share. */
    public function net(): int
    {
        return $this->line_total_minor - $this->discount_minor;
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<TaxRate, $this>
     */
    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    protected function casts(): array
    {
        return [
            'unit_price_minor' => 'integer',
            'line_total_minor' => 'integer',
            'discount_minor' => 'integer',
            'tax_minor' => 'integer',
            'line_number' => 'integer',
        ];
    }
}
