<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bank or cash account money moves through, tied to its ledger account.
 * Its balance is that ledger account's balance; nothing is stored here.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property int $account_id
 * @property string $currency
 * @property CarbonImmutable|null $last_reconciled_on
 * @property int $opening_balance_minor
 * @property CarbonImmutable|null $reconcile_from
 * @property array<string, mixed>|null $import_mapping
 * @property bool $is_archived
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class BankAccount extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = [
        'name', 'account_id', 'currency', 'last_reconciled_on', 'is_archived', 'opening_balance_minor', 'reconcile_from', 'import_mapping',
    ];

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function auditType(): string
    {
        return 'bank-accounts';
    }

    public function auditSnapshot(): array
    {
        return [
            'name' => $this->name,
            'account_id' => $this->account_id,
            'currency' => $this->currency,
            'is_archived' => $this->is_archived,
            'opening_balance' => $this->opening_balance_minor,
            'reconcile_from' => $this->reconcile_from?->format('Y-m-d'),
        ];
    }

    protected function casts(): array
    {
        return [
            'last_reconciled_on' => 'immutable_date',
            'is_archived' => 'boolean',
            'opening_balance_minor' => 'integer',
            'reconcile_from' => 'immutable_date',
            'import_mapping' => 'array',
        ];
    }
}
