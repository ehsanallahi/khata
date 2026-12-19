<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\TaxRates\SaveTaxRate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\ListPartiesRequest;
use App\Http\Requests\TaxRates\TaxRateRequest;
use App\Http\Resources\TaxRateResource;
use App\Models\TaxRate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class TaxRateController extends Controller
{
    public function index(ListPartiesRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', TaxRate::class);

        $query = TaxRate::query()->orderBy('name')->orderBy('id');

        if ($request->has('archived')) {
            $query->where('is_archived', $request->boolean('archived'));
        }

        return TaxRateResource::collection($query->paginate($request->integer('per_page', 100)));
    }

    public function store(TaxRateRequest $request, SaveTaxRate $save): JsonResponse
    {
        Gate::authorize('create', TaxRate::class);

        return (new TaxRateResource($save->execute(null, $request->validated())))->response()->setStatusCode(201);
    }

    public function update(TaxRateRequest $request, TaxRate $taxRate, SaveTaxRate $save): TaxRateResource
    {
        Gate::authorize('update', $taxRate);

        return new TaxRateResource($save->execute($taxRate, $request->validated()));
    }
}
