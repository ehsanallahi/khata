<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Records\DeleteRecord;
use App\Actions\Vendors\SaveVendor;
use App\Documents\PartyBalances;
use App\Documents\PartyView;
use App\Exceptions\PartyInUse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\ListPartiesRequest;
use App\Http\Requests\Vendors\VendorRequest;
use App\Http\Resources\VendorResource;
use App\Models\Vendor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Vendors (FR-4). Deleting one with documents fails with party_in_use; archive it instead.
 */
final class VendorController extends Controller
{
    public function index(ListPartiesRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Vendor::class);

        $query = Vendor::query();

        if ($request->filled('q')) {
            $like = '%'.addcslashes($request->string('q')->toString(), '%_\\').'%';
            $query->where(fn ($q) => $q->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like));
        }

        if ($request->has('archived')) {
            $query->where('is_archived', $request->boolean('archived'));
        }

        $sort = $request->string('sort', 'name')->toString();
        $query->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')->orderBy('id');

        $page = $query->paginate($request->integer('per_page', 50));
        $ids = array_values(array_map(static fn (Vendor $p): int => $p->id, $page->items()));
        $balances = PartyBalances::vendors($ids);

        $page->setCollection($page->getCollection()->map(
            static fn (Vendor $p): PartyView => new PartyView($p, $balances[$p->id]['outstanding'], $balances[$p->id]['credit']),
        ));

        return VendorResource::collection($page);
    }

    public function show(Vendor $vendor): VendorResource
    {
        Gate::authorize('view', $vendor);

        return $this->resource($vendor);
    }

    public function store(VendorRequest $request, SaveVendor $save): JsonResponse
    {
        Gate::authorize('create', Vendor::class);

        return $this->resource($save->execute(null, $request->validated()))->response()->setStatusCode(201);
    }

    public function update(VendorRequest $request, Vendor $vendor, SaveVendor $save): VendorResource
    {
        Gate::authorize('update', $vendor);

        return $this->resource($save->execute($vendor, $request->validated()));
    }

    public function destroy(Vendor $vendor, DeleteRecord $delete): Response
    {
        Gate::authorize('delete', $vendor);

        $delete->execute($vendor, new PartyInUse);

        return response()->noContent();
    }

    private function resource(Vendor $vendor): VendorResource
    {
        $balance = PartyBalances::vendors([$vendor->id])[$vendor->id];

        return new VendorResource(new PartyView($vendor, $balance['outstanding'], $balance['credit']));
    }
}
