<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One unit of `base` is worth `rate` units of `quote` on `rate_date`.
 * Append-only in the database (FR-8.3).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $base
 * @property string $quote
 * @property string $rate
 * @property CarbonImmutable $rate_date
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
final class ExchangeRate extends Model implements Auditable
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['base', 'quote', 'rate', 'rate_date', 'created_by'];

    public function auditType(): string
    {
        return 'exchange-rates';
    }

    public function auditSnapshot(): array
    {
        return [
            'base' => $this->base,
            'quote' => $this->quote,
            'rate' => $this->rate,
            'rate_date' => $this->rate_date->format('Y-m-d'),
        ];
    }

    protected function casts(): array
    {
        return [
            'rate_date' => 'immutable_date',
        ];
    }
}
