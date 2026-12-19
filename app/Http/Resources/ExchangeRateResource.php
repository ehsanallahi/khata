<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ExchangeRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * @property-read ExchangeRate $resource
 */
final class ExchangeRateResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'exchange-rates';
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
            'base' => $rate->base,
            'quote' => $rate->quote,
            'rate' => $rate->rate,
            'rate_date' => $rate->rate_date->format('Y-m-d'),
            'created_at' => $rate->created_at->toIso8601String(),
        ];
    }
}
