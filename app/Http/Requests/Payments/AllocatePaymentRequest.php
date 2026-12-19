<?php

declare(strict_types=1);

namespace App\Http\Requests\Payments;

use App\Enums\PaymentDirection;
use App\Http\Requests\Concerns\ValidatesDocuments;
use App\Models\Payment;
use Illuminate\Foundation\Http\FormRequest;

final class AllocatePaymentRequest extends FormRequest
{
    use ValidatesDocuments;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $payment = $this->route('payment');
        $table = $payment instanceof Payment && $payment->direction === PaymentDirection::Made ? 'bills' : 'invoices';

        return [
            'allocations' => ['required', 'array', 'min:1', 'max:200'],
            'allocations.*' => ['array:document_id,amount'],
            'allocations.*.document_id' => ['required', ...$this->tenantExists($table)],
            'allocations.*.amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
