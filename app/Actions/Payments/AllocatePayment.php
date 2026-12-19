<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Documents\Allocator;
use App\Enums\PaymentDirection;
use App\Models\Allocation;
use App\Models\Bill;
use App\Models\Invoice;
use App\Models\Payment;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-5.2: apply a payment's unallocated remainder (the party's credit) to
 * open documents later. Dated $date, else today, but never before either
 * document.
 */
final readonly class AllocatePayment
{
    public function __construct(
        private Allocator $allocator,
        private TenantContext $context,
    ) {}

    /**
     * @param  list<array{document_id: int, amount: int}>  $allocations
     * @return list<Allocation>
     */
    public function execute(Payment $payment, array $allocations, ?CarbonImmutable $date = null): array
    {
        return DB::transaction(function () use ($payment, $allocations, $date): array {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $date ??= $this->context->today();

            $amounts = [];
            foreach ($allocations as $row) {
                $amounts[$row['document_id']] = ($amounts[$row['document_id']] ?? 0) + $row['amount'];
            }
            ksort($amounts);

            $model = $locked->direction === PaymentDirection::Received ? Invoice::class : Bill::class;
            $created = [];

            foreach ($amounts as $documentId => $amount) {
                $target = $model::query()->lockForUpdate()->findOrFail($documentId);
                $created[] = $this->allocator->allocate($locked, $target, $amount, $date);
            }

            return $created;
        });
    }
}
