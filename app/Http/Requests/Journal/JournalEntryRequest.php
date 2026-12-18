<?php

declare(strict_types=1);

namespace App\Http\Requests\Journal;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shape of a manual journal entry, for create and update. Amounts are
 * integer minor units. Balance is not checked here — the domain object does
 * that and answers with 422 unbalanced_entry.
 */
final class JournalEntryRequest extends FormRequest
{
    private const int MAX_AMOUNT = 999_999_999_999_999;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $tenantId = app(TenantContext::class)->id();

        return [
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:1000'],
            'reference' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:500'],
            'lines.*' => ['array:account_id,debit,credit,currency,fx_rate,memo'],
            'lines.*.account_id' => [
                'required', 'integer',
                Rule::exists('accounts', 'id')->where('tenant_id', $tenantId),
            ],
            'lines.*.debit' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'lines.*.credit' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'lines.*.currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'lines.*.fx_rate' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,8})?$/'],
            'lines.*.memo' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var array<int, array<string, mixed>> $lines */
                $lines = (array) $this->input('lines', []);

                foreach ($lines as $index => $line) {
                    $debit = (int) ($line['debit'] ?? 0);
                    $credit = (int) ($line['credit'] ?? 0);

                    if (($debit > 0) === ($credit > 0)) {
                        $validator->errors()->add("lines.{$index}", __('validation.journal_line_one_side'));
                    }
                }
            },
        ];
    }
}
