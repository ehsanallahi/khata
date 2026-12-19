<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Documents\DeleteDraftDocument;
use App\Actions\Documents\VoidDocument;
use App\Actions\Purchases\ApproveBill;
use App\Actions\Purchases\SaveBillDraft;
use App\Documents\DocumentSearch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DatedActionRequest;
use App\Http\Requests\Documents\ListDocumentsRequest;
use App\Http\Requests\Purchases\BillRequest;
use App\Http\Resources\BillResource;
use App\Models\Bill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Bills (FR-4.1). Approving posts; PATCH and DELETE touch drafts only.
 */
final class BillController extends Controller
{
    public function index(ListDocumentsRequest $request, DocumentSearch $search): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Bill::class);

        $query = $search->apply(self::withSettlement(Bill::query())->with('vendor'), $request->validated(), [
            'date' => 'bill_date', 'party' => 'vendor_id', 'posted' => 'approved',
            'allocation' => 'bill_id', 'total' => 'total_minor', 'due' => 'due_date',
        ]);

        return BillResource::collection($query->paginate($request->integer('per_page', 50)));
    }

    public function show(Bill $bill): BillResource
    {
        Gate::authorize('view', $bill);

        return $this->resource($bill);
    }

    public function store(BillRequest $request, SaveBillDraft $save): JsonResponse
    {
        Gate::authorize('create', Bill::class);

        return $this->resource($save->execute(null, $request->payload()))->response()->setStatusCode(201);
    }

    public function update(BillRequest $request, Bill $bill, SaveBillDraft $save): BillResource
    {
        Gate::authorize('update', $bill);

        return $this->resource($save->execute($bill, $request->payload()));
    }

    public function destroy(Bill $bill, DeleteDraftDocument $delete): Response
    {
        Gate::authorize('delete', $bill);

        $delete->execute($bill);

        return response()->noContent();
    }

    public function approve(Bill $bill, ApproveBill $approve): BillResource
    {
        Gate::authorize('post', $bill);

        return $this->resource($approve->execute($bill));
    }

    public function void(DatedActionRequest $request, Bill $bill, VoidDocument $void): BillResource
    {
        Gate::authorize('post', $bill);

        $void->execute($bill, $request->actionDate());

        return $this->resource($bill);
    }

    private function resource(Bill $bill): BillResource
    {
        return new BillResource(self::withSettlement(Bill::query())
            ->with(['vendor', 'lines.account', 'lines.taxRate', 'allocations.payment', 'attachments'])
            ->findOrFail($bill->id));
    }

    /**
     * @param  Builder<Bill>  $query
     * @return Builder<Bill>
     */
    private static function withSettlement(Builder $query): Builder
    {
        return $query->withSum(['allocations as allocated_minor' => fn ($q) => $q->whereNull('reversed_at')], 'amount_minor');
    }
}
