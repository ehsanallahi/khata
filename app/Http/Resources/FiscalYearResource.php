<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\FiscalYear;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * @property-read FiscalYear $resource
 */
final class FiscalYearResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'fiscal-years';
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
        $year = $this->resource;

        return [
            'starts_on' => $year->starts_on->format('Y-m-d'),
            'ends_on' => $year->ends_on->format('Y-m-d'),
            'status' => $year->status->value,
            'closing_entry_id' => $year->closing_entry_id,
            'closed_at' => $year->closed_at?->toIso8601String(),
        ];
    }
}
