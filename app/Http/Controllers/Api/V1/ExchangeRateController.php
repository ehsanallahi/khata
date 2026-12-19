<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\ExchangeRates\RecordExchangeRate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\ListDocumentsRequest;
use App\Http\Requests\ExchangeRates\ExchangeRateRequest;
use App\Http\Resources\ExchangeRateResource;
use App\Models\ExchangeRate;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * FR-8.3: rates are recorded, never edited; there is no update or delete.
 */
final class ExchangeRateController extends Controller
{
    public function index(ListDocumentsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ExchangeRate::class);

        $query = ExchangeRate::query()->orderByDesc('rate_date')->orderBy('base');

        if ($request->filled('q')) {
            $query->where('base', strtoupper($request->string('q')->toString()));
        }

        return ExchangeRateResource::collection($query->paginate($request->integer('per_page', 100)));
    }

    public function store(ExchangeRateRequest $request, RecordExchangeRate $record, TenantContext $context): JsonResponse
    {
        Gate::authorize('create', ExchangeRate::class);

        $rate = $record->execute(
            $request->string('currency')->toString(),
            $context->tenant()->base_currency,
            $request->string('rate')->toString(),
            $request->string('rate_date')->toString(),
        );

        return (new ExchangeRateResource($rate))->response()->setStatusCode(201);
    }
}
