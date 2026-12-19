<?php

declare(strict_types=1);

namespace App\Http\Requests\Audit;

use Illuminate\Foundation\Http\FormRequest;

final class ListAuditLogsRequest extends FormRequest
{
    /** Every Auditable::auditType() a record's history can be asked for. */
    public const array TYPES = [
        'journal-entries', 'accounts', 'periods', 'fiscal-years',
        'customers', 'vendors', 'tax-rates', 'bank-accounts', 'exchange-rates',
        'invoices', 'credit-notes', 'bills', 'expenses', 'payments', 'allocations', 'attachments',
        'bank-statements', 'bank-statement-lines', 'bank-rules', 'reconciliations',
    ];

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'auditable_type' => ['nullable', 'in:'.implode(',', self::TYPES)],
            'auditable_id' => ['nullable', 'integer', 'required_with:auditable_type'],
            'sort' => ['nullable', 'in:created_at,-created_at'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }
}
