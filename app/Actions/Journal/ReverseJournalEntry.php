<?php

declare(strict_types=1);

namespace App\Actions\Journal;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Banking\ReversalGuard;
use App\Ledger\Events\JournalEntryPosted;
use App\Models\JournalEntry as JournalEntryModel;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Posting\Poster;

/**
 * FR-2.3: the one action a posted entry offers. Posts a mirrored entry,
 * dated today in the tenant's timezone unless a date is given, linked to the
 * original by reversed_entry_id. The original row is never touched.
 */
final readonly class ReverseJournalEntry
{
    public function __construct(
        private Poster $poster,
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    public function execute(JournalEntryModel $original, ?DateTimeImmutable $date = null, ?string $description = null): JournalEntryModel
    {
        $date ??= CarbonImmutable::now($this->context->tenant()->timezone)->startOfDay()->toDateTimeImmutable();

        return DB::transaction(function () use ($original, $date, $description): JournalEntryModel {
            // Two concurrent reversals of one entry: the second waits here,
            // then sees the first and fails with entry_already_reversed. The
            // partial unique index on reversed_entry_id backs this up.
            $locked = JournalEntryModel::query()->lockForUpdate()->findOrFail($original->id);

            // A bank line cleared against a statement cannot be reversed
            // out from under it (FR-6.7).
            ReversalGuard::check($locked->id);

            $result = $this->poster->reverse($original->id, $date, $description);

            event(new JournalEntryPosted($this->context->id(), $result->entryId));

            $reversal = JournalEntryModel::query()->findOrFail($result->entryId);

            // The original row is unchanged (it is immutable); the log records
            // which entry now reverses it.
            $this->audit->record(AuditEvent::Reversed, $locked, null, ['reversed_by_entry_id' => $reversal->id]);
            $this->audit->record(AuditEvent::Posted, $reversal, null, $reversal->auditSnapshot());

            return $reversal;
        });
    }
}
