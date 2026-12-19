<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;
use RaviStack\Ledger\Account\Side;
use RaviStack\Ledger\Money\Money;

/**
 * A node in the chart of accounts. Holds no balance column — balances are
 * always derived from posted journal lines (SRS §3 "What this rules out").
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $parent_id
 * @property string $code
 * @property string $name
 * @property AccountType $type
 * @property string|null $subtype
 * @property string|null $currency
 * @property bool $is_postable
 * @property bool $is_archived
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Account extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = [
        'parent_id',
        'code',
        'name',
        'type',
        'subtype',
        'currency',
        'is_postable',
        'is_archived',
    ];

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * The balance from posted lines dated on or before $date, in the
     * tenant's base currency, signed debit-positive: an asset with more
     * debits than credits is positive, a liability in credit is negative.
     * Use normalBalanceAsOf() for the sign an accountant expects.
     */
    public function balanceAsOf(DateTimeInterface $date): Money
    {
        $net = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.tenant_id', $this->tenant_id)
            ->where('l.account_id', $this->id)
            ->where('e.status', 'posted')
            ->where('e.entry_date', '<=', $date->format('Y-m-d'))
            ->selectRaw('coalesce(sum(l.base_debit_minor - l.base_credit_minor), 0) as net')
            ->value('net');

        return Money::of((int) $net, $this->tenant()->value('base_currency'));
    }

    /**
     * The balance with the account type's normal sign: positive when an
     * asset or expense is in debit, or a liability, equity or income account
     * is in credit.
     */
    public function normalBalanceAsOf(DateTimeInterface $date): Money
    {
        $balance = $this->balanceAsOf($date);

        return $this->type->normalSide() === Side::Debit ? $balance : $balance->negate();
    }

    public function auditType(): string
    {
        return 'accounts';
    }

    public function auditSnapshot(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type->value,
            'subtype' => $this->subtype,
            'parent_id' => $this->parent_id,
            'currency' => $this->currency,
            'is_postable' => $this->is_postable,
            'is_archived' => $this->is_archived,
        ];
    }

    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'is_postable' => 'boolean',
            'is_archived' => 'boolean',
        ];
    }
}
