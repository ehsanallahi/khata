<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $email
 * @property string $currency
 * @property int $payment_terms_days
 * @property int|null $payable_account_id
 * @property bool $is_archived
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Vendor extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = ['name', 'email', 'currency', 'payment_terms_days', 'payable_account_id', 'is_archived'];

    /**
     * @return BelongsTo<Account, $this>
     */
    public function payableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payable_account_id');
    }

    public function auditType(): string
    {
        return 'vendors';
    }

    public function auditSnapshot(): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'currency' => $this->currency,
            'payment_terms_days' => $this->payment_terms_days,
            'payable_account_id' => $this->payable_account_id,
            'is_archived' => $this->is_archived,
        ];
    }

    protected function casts(): array
    {
        return [
            'payment_terms_days' => 'integer',
            'is_archived' => 'boolean',
        ];
    }
}
