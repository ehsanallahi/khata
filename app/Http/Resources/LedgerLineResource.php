<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\MoneyFormatter;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use RaviStack\Ledger\Money\Money;

/**
 * One posted line in an account's ledger, with the running balance after
 * it (normal-signed for the account's type). Base currency throughout.
 *
 * @property-read object{line_id: int, entry_id: int, entry_number: int, entry_date: string, description: string, reference: ?string, memo: ?string, debit: int, credit: int, running: int} $resource
 */
final class LedgerLineResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'ledger-lines';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource->line_id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $line = $this->resource;
        $base = app(TenantContext::class)->tenant()->base_currency;

        return [
            'entry_id' => $line->entry_id,
            'entry_number' => $line->entry_number,
            'entry_date' => $line->entry_date,
            'description' => $line->description,
            'reference' => $line->reference,
            'memo' => $line->memo,
            'debit' => MoneyFormatter::toArray(Money::of($line->debit, $base)),
            'credit' => MoneyFormatter::toArray(Money::of($line->credit, $base)),
            'balance' => MoneyFormatter::toArray(Money::of($line->running, $base)),
        ];
    }
}
