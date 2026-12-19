<?php

declare(strict_types=1);

namespace App\Actions\ExchangeRates;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Models\ExchangeRate;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;

/**
 * Record the rate for a currency on a date (FR-8.3). Rates are append-only:
 * a date that already has a rate keeps it (the unique index refuses a
 * second one), so a past document can never be re-valued by an edit.
 */
final readonly class RecordExchangeRate
{
    public function __construct(private AuditLogger $audit) {}

    public function execute(string $base, string $quote, string $rate, string $date): ExchangeRate
    {
        return DB::transaction(function () use ($base, $quote, $rate, $date): ExchangeRate {
            $record = ExchangeRate::query()->create([
                'base' => $base,
                'quote' => $quote,
                'rate' => $rate,
                'rate_date' => $date,
                'created_by' => Actor::id(),
            ]);

            $this->audit->record(AuditEvent::Created, $record, null, $record->auditSnapshot());

            return $record;
        });
    }
}
