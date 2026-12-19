<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tax rate as a percentage. Document lines copy the rate when they are
 * written, so editing a rate never changes an issued document.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $rate
 * @property int|null $collected_account_id
 * @property int|null $paid_account_id
 * @property CarbonImmutable|null $effective_from
 * @property bool $is_archived
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class TaxRate extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = ['name', 'rate', 'collected_account_id', 'paid_account_id', 'effective_from', 'is_archived'];

    /**
     * @return BelongsTo<Account, $this>
     */
    public function collectedAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'collected_account_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function paidAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_account_id');
    }

    public function auditType(): string
    {
        return 'tax-rates';
    }

    public function auditSnapshot(): array
    {
        return [
            'name' => $this->name,
            'rate' => $this->rate,
            'collected_account_id' => $this->collected_account_id,
            'paid_account_id' => $this->paid_account_id,
            'effective_from' => $this->effective_from?->format('Y-m-d'),
            'is_archived' => $this->is_archived,
        ];
    }

    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
            'is_archived' => 'boolean',
        ];
    }
}
