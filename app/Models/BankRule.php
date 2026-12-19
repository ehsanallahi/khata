<?php

declare(strict_types=1);

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\BankRuleField;
use App\Enums\BankRuleOperator;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Categorises recurring statement lines (FR-6.5). A rule only proposes an
 * entry; the user confirms it before anything posts. Rules are tried in
 * priority order (lowest first, then id) and the first match wins.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $bank_account_id
 * @property string $name
 * @property int $priority
 * @property BankRuleField $match_field
 * @property BankRuleOperator $match_operator
 * @property string $match_value
 * @property int $target_account_id
 * @property string|null $set_description
 * @property bool $is_active
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class BankRule extends Model implements Auditable
{
    use BelongsToTenant;

    protected $fillable = [
        'bank_account_id', 'name', 'priority', 'match_field', 'match_operator', 'match_value', 'target_account_id',
        'set_description', 'is_active',
    ];

    /**
     * @return BelongsTo<BankAccount, $this>
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function targetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'target_account_id');
    }

    public function matches(BankStatementLine $line): bool
    {
        if (! $this->is_active || ($this->bank_account_id !== null && $this->bank_account_id !== $line->bank_account_id)) {
            return false;
        }

        $text = $this->match_field === BankRuleField::Reference ? ($line->reference ?? '') : $line->description;

        return $text !== '' && $this->match_operator->matches($text, $this->match_value);
    }

    public function auditType(): string
    {
        return 'bank-rules';
    }

    public function auditSnapshot(): array
    {
        return [
            'bank_account_id' => $this->bank_account_id,
            'name' => $this->name,
            'priority' => $this->priority,
            'match_field' => $this->match_field->value,
            'match_operator' => $this->match_operator->value,
            'match_value' => $this->match_value,
            'target_account_id' => $this->target_account_id,
            'set_description' => $this->set_description,
            'is_active' => $this->is_active,
        ];
    }

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'match_field' => BankRuleField::class,
            'match_operator' => BankRuleOperator::class,
            'is_active' => 'boolean',
        ];
    }
}
