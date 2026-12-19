<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\TaxRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * @property-read TaxRate $resource
 */
final class TaxRateResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'tax-rates';
    }

    public function toId(Request $request): string
    {
        return (string) $this->resource->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        $rate = $this->resource;

        return [
            'name' => $rate->name,
            'rate' => $rate->rate,
            'collected_account_id' => $rate->collected_account_id,
            'paid_account_id' => $rate->paid_account_id,
            'effective_from' => $rate->effective_from?->format('Y-m-d'),
            'is_archived' => $rate->is_archived,
        ];
    }
}
