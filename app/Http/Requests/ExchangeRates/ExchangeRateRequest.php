<?php

declare(strict_types=1);

namespace App\Http\Requests\ExchangeRates;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One unit of `currency` is worth `rate` units of the tenant's base
 * currency on `rate_date`. A date already rated is refused: rates are never
 * overwritten (FR-8.3).
 */
final class ExchangeRateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenant = app(TenantContext::class)->tenant();

        return [
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/', Rule::notIn([$tenant->base_currency])],
            'rate' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,8})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'rate_date' => [
                'required', 'date_format:Y-m-d',
                Rule::unique('exchange_rates', 'rate_date')
                    ->where('tenant_id', $tenant->id)
                    ->where('base', $this->input('currency'))
                    ->where('quote', $tenant->base_currency),
            ],
        ];
    }
}
