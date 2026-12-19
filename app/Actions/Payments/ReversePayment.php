<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Journal\ReverseJournalEntry;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\Allocator;
use App\Enums\PaymentDirection;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentNotPosted;
use App\Models\Allocation;
use App\Models\Bill;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-5.4: a payment is never deleted; it is reversed. Its allocations are
 * marked reversed (with their FX entries reversed), which reopens the
 * documents they settled, then its journal entry is reversed. Dated $date,
 * else today, but never before the payment.
 */
final readonly class ReversePayment
{
    public function __construct(
        private ReverseJournalEntry $reverse,
        private Allocator $allocator,
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    public function execute(Payment $payment, ?CarbonImmutable $date = null): Payment
    {
        return DB::transaction(function () use ($payment, $date): Payment {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status !== PaymentStatus::Posted) {
                throw new PaymentNotPosted;
            }

            $before = $locked->auditSnapshot();
            $date = ($date ?? $this->context->today())->max($locked->payment_date);
            $model = $locked->direction === PaymentDirection::Received ? Invoice::class : Bill::class;
            $column = $locked->direction === PaymentDirection::Received ? 'invoice_id' : 'bill_id';

            $allocations = Allocation::query()->active()->where('payment_id', $locked->id)->orderBy($column)->get();

            foreach ($allocations as $allocation) {
                $model::query()->lockForUpdate()->findOrFail($allocation->getAttribute($column));
                $this->allocator->reverse($allocation, $date);
            }

            $reversal = $this->reverse->execute(
                JournalEntry::query()->findOrFail($locked->journal_entry_id),
                $date->toDateTimeImmutable(),
                "Reversal of payment {$locked->number}",
            );

            $locked->forceFill([
                'status' => PaymentStatus::Reversed,
                'reversal_entry_id' => $reversal->id,
                'reversed_at' => CarbonImmutable::now(),
            ])->save();

            $this->audit->record(AuditEvent::Reversed, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
