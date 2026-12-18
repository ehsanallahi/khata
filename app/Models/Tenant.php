<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $base_currency
 * @property int $fiscal_year_start_month
 * @property string $timezone
 * @property array<string, mixed> $settings
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'base_currency',
        'fiscal_year_start_month',
        'timezone',
        'settings',
    ];

    protected $attributes = [
        'settings' => '{}',
    ];

    /**
     * @return BelongsToMany<User, $this, Membership, 'membership'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(Membership::class)
            ->as('membership')
            ->withPivot('role')
            ->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'fiscal_year_start_month' => 'integer',
            'settings' => 'array',
        ];
    }
}
