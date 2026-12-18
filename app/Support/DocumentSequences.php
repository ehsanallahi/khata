<?php

declare(strict_types=1);

namespace App\Support;

use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Gapless per-tenant counters (journal entry numbers, later invoice numbers).
 *
 * One upsert takes a row lock held until the transaction ends, so concurrent
 * callers queue behind each other, and a rolled-back transaction gives its
 * number back. Must be called inside a transaction.
 */
final readonly class DocumentSequences
{
    public function __construct(private TenantContext $context) {}

    public function next(string $name): int
    {
        $row = DB::selectOne(
            <<<'SQL'
                insert into document_sequences (tenant_id, name, last_value) values (?, ?, 1)
                on conflict (tenant_id, name) do update set last_value = document_sequences.last_value + 1
                returning last_value
                SQL,
            [$this->context->id(), $name],
        );

        return (int) $row->last_value;
    }
}
