<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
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
final class FiscalYear extends Model implements Auditable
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

    public function auditType(): string
    {
        return 'fiscal-years';
    }

    public function auditSnapshot(): array
    {
        return [
            'starts_on' => $this->starts_on->format('Y-m-d'),
            'ends_on' => $this->ends_on->format('Y-m-d'),
            'status' => $this->status->value,
        ];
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
