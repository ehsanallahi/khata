<?php

declare(strict_types=1);

namespace App\Http\Requests\Banking;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** Start (POST) or correct (PATCH) a reconciliation. */
final class ReconciliationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'statement_date' => [$required, 'date_format:Y-m-d'],
            'closing_balance' => [$required, 'integer', 'between:-999999999999999,999999999999999'],
        ];
    }

    public function statementDate(): ?CarbonImmutable
    {
        return $this->filled('statement_date') ? CarbonImmutable::parse($this->string('statement_date')->toString()) : null;
    }

    public function closingBalance(): ?int
    {
        return $this->has('closing_balance') ? $this->integer('closing_balance') : null;
    }
}
