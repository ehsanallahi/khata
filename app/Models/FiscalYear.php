<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FiscalYearStatus;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property FiscalYearStatus $status
 */
final class FiscalYear extends Model
{
    use BelongsToTenant;

    protected $fillable = ['starts_on', 'ends_on', 'status'];

    /**
     * @return HasMany<Period, $this>
     */
    public function periods(): HasMany
    {
        return $this->hasMany(Period::class)->orderBy('starts_on');
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'status' => FiscalYearStatus::class,
        ];
    }
}
