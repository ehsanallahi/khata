<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Customers\SaveCustomer;
use App\Actions\Records\DeleteRecord;
use App\Documents\PartyBalances;
use App\Documents\PartyView;
use App\Exceptions\PartyInUse;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\CustomerRequest;
use App\Http\Requests\Documents\ListPartiesRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Customers (FR-3). Deleting one with documents fails with party_in_use; archive it instead.
 */
final class CustomerController extends Controller
{
    public function index(ListPartiesRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Customer::class);

        $query = Customer::query();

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
        $ids = array_values(array_map(static fn (Customer $p): int => $p->id, $page->items()));
        $balances = PartyBalances::customers($ids);

        $page->setCollection($page->getCollection()->map(
            static fn (Customer $p): PartyView => new PartyView($p, $balances[$p->id]['outstanding'], $balances[$p->id]['credit']),
        ));

        return CustomerResource::collection($page);
    }

    public function show(Customer $customer): CustomerResource
    {
        Gate::authorize('view', $customer);

        return $this->resource($customer);
    }

    public function store(CustomerRequest $request, SaveCustomer $save): JsonResponse
    {
        Gate::authorize('create', Customer::class);

        return $this->resource($save->execute(null, $request->validated()))->response()->setStatusCode(201);
    }

    public function update(CustomerRequest $request, Customer $customer, SaveCustomer $save): CustomerResource
    {
        Gate::authorize('update', $customer);

        return $this->resource($save->execute($customer, $request->validated()));
    }

    public function destroy(Customer $customer, DeleteRecord $delete): Response
    {
        Gate::authorize('delete', $customer);

        $delete->execute($customer, new PartyInUse);

        return response()->noContent();
    }

    private function resource(Customer $customer): CustomerResource
    {
        $balance = PartyBalances::customers([$customer->id])[$customer->id];

        return new CustomerResource(new PartyView($customer, $balance['outstanding'], $balance['credit']));
    }
}
