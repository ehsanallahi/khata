<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Period;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use LogicException;

/**
 * Expects fiscalYear eager-loaded.
 *
 * @property-read Period $resource
 */
final class PeriodResource extends JsonApiResource
{
    public function toType(Request $request): string
    {
        return 'periods';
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
        $period = $this->resource;
        $year = $period->fiscalYear ?? throw new LogicException("Period {$period->id} has no fiscal year.");

        return [
            'starts_on' => $period->starts_on->format('Y-m-d'),
            'ends_on' => $period->ends_on->format('Y-m-d'),
            'status' => $period->status->value,
            'fiscal_year' => [
                'id' => $year->id,
                'starts_on' => $year->starts_on->format('Y-m-d'),
                'ends_on' => $year->ends_on->format('Y-m-d'),
                'status' => $year->status->value,
                'closing_entry_id' => $year->closing_entry_id,
            ],
        ];
    }
}
