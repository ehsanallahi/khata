<?php

declare(strict_types=1);

namespace App\Actions\Purchases;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\DocumentPoster;
use App\Documents\DraftWriter;
use App\Documents\ExchangeRates;
use App\Enums\DocumentStatus;
use App\Exceptions\InvalidBankAccount;
use App\Exceptions\PartyArchived;
use App\Exceptions\PartyCurrencyMismatch;
use App\Models\BankAccount;
use App\Models\Expense;
use App\Models\Vendor;
use App\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-4.2: record and post an expense in one step: a bill paid on the spot,
 * Dr expense per line / Dr tax recoverable / Cr the bank account. Written as
 * a draft and posted inside one transaction, so no draft ever survives.
 */
final readonly class RecordExpense
{
    public function __construct(
        private DocumentPoster $poster,
        private ExchangeRates $rates,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{bank_account_id: int, vendor_id?: int|null, expense_date: string, fx_rate?: string|null, reference?: string|null, notes?: string|null, lines: list<array{description: string, quantity: string|int|float, unit_price: int, account_id: int, tax_rate_id?: int|null}>}  $data
     */
    public function execute(array $data): Expense
    {
        return DB::transaction(function () use ($data): Expense {
            $bank = BankAccount::query()->findOrFail($data['bank_account_id']);
            $vendor = isset($data['vendor_id']) ? Vendor::query()->findOrFail($data['vendor_id']) : null;

            if ($bank->is_archived) {
                throw new InvalidBankAccount('The bank account is archived.');
            }

            if ($vendor?->is_archived) {
                throw new PartyArchived;
            }

            if ($vendor !== null && $vendor->currency !== $bank->currency) {
                throw new PartyCurrencyMismatch("The vendor uses {$vendor->currency}; the bank account is in {$bank->currency}.");
            }

            $date = CarbonImmutable::parse($data['expense_date']);

            $expense = new Expense;
            $expense->fill([
                'vendor_id' => $vendor?->id,
                'bank_account_id' => $bank->id,
                'expense_date' => $date->format('Y-m-d'),
                'currency' => $bank->currency,
                'fx_rate' => $this->rates->resolve($bank->currency, $date, $data['fx_rate'] ?? null)->value,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ])->forceFill(['status' => DocumentStatus::Draft, 'created_by' => Actor::id()])->save();

            DraftWriter::write($expense, DraftWriter::inputs($data['lines']));

            $this->poster->post($expense, $bank->account_id, 'Expense', $vendor?->name, ['posted_at' => CarbonImmutable::now()]);

            $this->audit->record(AuditEvent::Posted, $expense, null, $expense->auditSnapshot());

            return $expense;
        });
    }
}
