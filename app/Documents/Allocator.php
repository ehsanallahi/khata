<?php

declare(strict_types=1);

namespace App\Documents;

use App\Actions\Journal\PostJournalEntry;
use App\Actions\Journal\ReverseJournalEntry;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Enums\DocumentStatus;
use App\Enums\PaymentDirection;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidAllocation;
use App\Exceptions\OverAllocated;
use App\Models\Allocation;
use App\Models\Bill;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\JournalEntry as JournalEntryModel;
use App\Models\Payment;
use App\Support\Actor;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Journal\SourceRef;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * Applies part of a payment or credit note to an invoice or bill, and undoes
 * that when the source is reversed. Runs inside the calling action's
 * transaction; the caller must already hold row locks on both documents, so
 * two allocations against one invoice cannot both see the same open amount.
 * The allocations_within_totals trigger checks the same rules at commit.
 *
 * Realised FX (FR-5.3). Each side's base value of the allocated amount is
 * worked out at that side's own rate. When the allocation settles the rest of
 * a document, its base value is whatever base is left on it, so a document
 * settled in several parts clears its control account to exactly zero in
 * base currency. If the two base values differ, an entry moves the
 * difference between the control account and the FX gain/loss account.
 */
final readonly class Allocator
{
    public function __construct(
        private PostJournalEntry $post,
        private ReverseJournalEntry $reverse,
        private SystemAccounts $systemAccounts,
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    public function allocate(Payment|CreditNote $source, Invoice|Bill $target, int $amount, CarbonImmutable $date): Allocation
    {
        $this->assertCompatible($source, $target, $date);

        $open = Settlement::open($target);
        $available = Settlement::unallocated($source);

        if ($amount <= 0 || $amount > $open || $amount > $available) {
            throw new OverAllocated(sprintf(
                'Cannot allocate %d: %d is open on %s and %d is left on %s.',
                $amount, $open, $target->number, $available, $source->number,
            ));
        }

        $targetBase = $this->baseShare($target, $amount, $amount === $open, 'target_base_minor');
        $sourceBase = $this->baseShare($source, $amount, $amount === $available, 'source_base_minor');

        $fxEntry = $targetBase === $sourceBase ? null : $this->postDifference($source, $target, $targetBase, $sourceBase, $date);

        $allocation = Allocation::query()->create([
            'payment_id' => $source instanceof Payment ? $source->id : null,
            'credit_note_id' => $source instanceof CreditNote ? $source->id : null,
            'invoice_id' => $target instanceof Invoice ? $target->id : null,
            'bill_id' => $target instanceof Bill ? $target->id : null,
            'allocation_date' => $date->format('Y-m-d'),
            'amount_minor' => $amount,
            'target_base_minor' => $targetBase,
            'source_base_minor' => $sourceBase,
            'fx_entry_id' => $fxEntry?->id,
            'created_by' => Actor::id(),
        ]);

        $this->audit->record(AuditEvent::Allocated, $allocation, null, $allocation->auditSnapshot());

        return $allocation;
    }

    /**
     * Mark an allocation reversed and reverse its FX entry, if it had one.
     */
    public function reverse(Allocation $allocation, CarbonImmutable $date): void
    {
        $before = $allocation->auditSnapshot();
        $fxReversal = null;

        if ($allocation->fx_entry_id !== null) {
            $fxReversal = $this->reverse->execute(
                JournalEntryModel::query()->findOrFail($allocation->fx_entry_id),
                $date->toDateTimeImmutable(),
            );
        }

        $allocation->forceFill([
            'reversed_at' => CarbonImmutable::now(),
            'fx_reversal_entry_id' => $fxReversal?->id,
        ])->save();

        $this->audit->record(AuditEvent::Reversed, $allocation, $before, $allocation->auditSnapshot());
    }

    private function assertCompatible(Payment|CreditNote $source, Invoice|Bill $target, CarbonImmutable $date): void
    {
        $sourcePosted = $source instanceof Payment
            ? $source->status === PaymentStatus::Posted
            : $source->status === DocumentStatus::Issued;

        if (! $sourcePosted || ! $target->isPosted()) {
            throw new InvalidAllocation('Both the payment or credit and the document must be posted and not void or reversed.');
        }

        $receivable = $target instanceof Invoice;

        if ($source instanceof Payment && ($source->direction === PaymentDirection::Received) !== $receivable) {
            throw new InvalidAllocation('Payments received apply to invoices; payments made apply to bills.');
        }

        if ($source instanceof CreditNote && ! $receivable) {
            throw new InvalidAllocation('Credit notes apply to invoices.');
        }

        $sourceParty = $source instanceof Payment ? $source->partyId() : $source->customer_id;

        if ($sourceParty !== $target->partyId()) {
            throw new InvalidAllocation('The payment or credit belongs to a different customer or vendor.');
        }

        if ($source->currency !== $target->currency) {
            throw new InvalidAllocation("The payment or credit is in {$source->currency}; the document is in {$target->currency}.");
        }

        if ($source->control_account_id !== $target->control_account_id) {
            throw new InvalidAllocation('The payment or credit and the document post to different control accounts.');
        }

        $sourceDate = $source instanceof Payment ? $source->payment_date : $source->issue_date;

        if ($date->lt($sourceDate) || $date->lt($target->documentDate())) {
            throw new InvalidAllocation('An allocation cannot be dated before either document.');
        }
    }

    /**
     * The base value of $amount on one side: converted at that side's rate,
     * or, when it settles the rest of the document, whatever base is left.
     *
     * @param  'target_base_minor'|'source_base_minor'  $column
     */
    private function baseShare(Invoice|Bill|Payment|CreditNote $document, int $amount, bool $settlesRest, string $column): int
    {
        if ($settlesRest) {
            $baseTotal = $document instanceof Payment ? (int) $document->base_amount_minor : (int) $document->base_total_minor;

            return $baseTotal - Settlement::allocatedBase($document, $column);
        }

        $base = new Currency($this->context->tenant()->base_currency);

        return $document->rate()->convert(Money::of($amount, $document->currency), $base)->amount;
    }

    /**
     * Clear the base difference left on the control account.
     *
     * On the receivable side the target (invoice) was debited at targetBase
     * and the source credited at sourceBase, so targetBase − sourceBase is
     * left in debit. On the payable side the signs flip.
     */
    private function postDifference(Payment|CreditNote $source, Invoice|Bill $target, int $targetBase, int $sourceBase, CarbonImmutable $date): JournalEntryModel
    {
        $base = new Currency($this->context->tenant()->base_currency);
        $residualInDebit = $target instanceof Invoice ? $targetBase - $sourceBase : $sourceBase - $targetBase;
        $difference = Money::of(abs($targetBase - $sourceBase), $base);

        $control = (int) $target->control_account_id;
        $fx = $this->systemAccounts->id(SystemAccounts::FX_GAIN_LOSS);

        $builder = (new JournalEntryBuilder(
            $base,
            $date->toDateTimeImmutable(),
            "Realised FX on {$target->number} settled by {$source->number}",
        ))->source(new SourceRef($target->sourceType(), $target->id))->reference($source->number);

        if ($residualInDebit > 0) {
            // The control account is left in debit: credit it, debit FX (a loss).
            $builder->credit($control, $difference, null, 'FX settlement')->debit($fx, $difference, null, 'Realised FX loss');
        } else {
            $builder->debit($control, $difference, null, 'FX settlement')->credit($fx, $difference, null, 'Realised FX gain');
        }

        return $this->post->execute($builder->build());
    }
}
