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
 * @property int|null $closing_entry_id
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 */
final class FiscalYear extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = ['starts_on', 'ends_on', 'status'];

    public function isClosed(): bool
    {
        return $this->status === FiscalYearStatus::Closed;
    }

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
            'closing_entry_id' => $this->closing_entry_id,
        ];
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'status' => FiscalYearStatus::class,
            'closed_at' => 'immutable_datetime',
        ];
    }
}
