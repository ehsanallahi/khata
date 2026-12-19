<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Holds no balance: what a customer owes is derived from their documents and
 * allocations (App\Documents\PartyBalances).
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $email
 * @property array<string, string|null>|null $billing_address
 * @property string $currency
 * @property int $payment_terms_days
 * @property int|null $receivable_account_id
 * @property bool $is_archived
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Customer extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = ['name', 'email', 'billing_address', 'currency', 'payment_terms_days', 'receivable_account_id', 'is_archived'];

    /**
     * @return BelongsTo<Account, $this>
     */
    public function receivableAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'receivable_account_id');
    }

    public function auditType(): string
    {
        return 'customers';
    }

    public function auditSnapshot(): array
    {
        return [
            'name' => $this->name,
            'email' => $this->email,
            'billing_address' => $this->billing_address,
            'currency' => $this->currency,
            'payment_terms_days' => $this->payment_terms_days,
            'receivable_account_id' => $this->receivable_account_id,
            'is_archived' => $this->is_archived,
        ];
    }

    protected function casts(): array
    {
        return [
            'billing_address' => 'array',
            'payment_terms_days' => 'integer',
            'is_archived' => 'boolean',
        ];
    }
}
