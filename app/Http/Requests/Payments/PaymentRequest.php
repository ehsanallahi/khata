<?php

declare(strict_types=1);

namespace App\Http\Requests\Payments;

use App\Enums\PaymentMethod;
use App\Http\Requests\Concerns\ValidatesDocuments;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * FR-5.1: a payment and its allocations[] in one request. party_id is a
 * customer for direction=received and a vendor for direction=made;
 * allocations name invoices or bills accordingly.
 */
final class PaymentRequest extends FormRequest
{
    use ValidatesDocuments;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $received = $this->input('direction') === 'received';

        return [
            'direction' => ['required', 'in:received,made'],
            'party_id' => ['required', ...$this->tenantExists($received ? 'customers' : 'vendors')],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'bank_account_id' => ['required', ...$this->tenantExists('bank_accounts')],
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'fx_rate' => ['nullable', 'string', 'regex:'.self::RATE_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'bank_amount' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'bank_fx_rate' => ['nullable', 'string', 'regex:'.self::RATE_PATTERN, 'not_regex:/^0+(\.0+)?$/'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'allocations' => ['sometimes', 'array', 'max:200'],
            'allocations.*' => ['array:document_id,amount'],
            'allocations.*.document_id' => ['required', ...$this->tenantExists($received ? 'invoices' : 'bills')],
            'allocations.*.amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $allocated = array_sum(array_map(
                    static fn (mixed $row): int => is_array($row) ? (int) ($row['amount'] ?? 0) : 0,
                    (array) $this->input('allocations', []),
                ));

                if ($allocated > (int) $this->input('amount')) {
                    $validator->errors()->add('allocations', __('validation.allocations_exceed_payment'));
                }
            },
        ];
    }

    /**
     * @return array{direction: string, party_id: int, payment_date: string, bank_account_id: int, amount: int, fx_rate: string|null, bank_amount: int|null, bank_fx_rate: string|null, method: string, reference: string|null, notes: string|null, allocations: list<array{document_id: int, amount: int}>}
     */
    public function payload(): array
    {
        return [
            'direction' => $this->string('direction')->toString(),
            'party_id' => $this->integer('party_id'),
            'payment_date' => $this->string('payment_date')->toString(),
            'bank_account_id' => $this->integer('bank_account_id'),
            'amount' => $this->integer('amount'),
            'fx_rate' => $this->optionalString('fx_rate'),
            'bank_amount' => $this->filled('bank_amount') ? $this->integer('bank_amount') : null,
            'bank_fx_rate' => $this->optionalString('bank_fx_rate'),
            'method' => $this->string('method')->toString(),
            'reference' => $this->optionalString('reference'),
            'notes' => $this->optionalString('notes'),
            'allocations' => $this->allocationsPayload(),
        ];
    }
}
