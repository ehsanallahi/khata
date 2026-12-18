<?php

declare(strict_types=1);

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RaviStack\Ledger\Period\PeriodStatus;

/**
 * A fiscal month. Status changes go through the period actions, which apply
 * PeriodStatus's transition rules; a database trigger keeps locked periods
 * locked regardless.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $fiscal_year_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property PeriodStatus $status
 */
final class Period extends Model
{
    use BelongsToTenant;

    protected $fillable = ['fiscal_year_id', 'starts_on', 'ends_on', 'status'];

    /**
     * @return BelongsTo<FiscalYear, $this>
     */
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'status' => PeriodStatus::class,
        ];
    }
}
