<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Documents\DeleteDraftDocument;
use App\Actions\Documents\VoidDocument;
use App\Actions\Sales\AllocateCreditNote;
use App\Actions\Sales\IssueCreditNote;
use App\Actions\Sales\SaveCreditNoteDraft;
use App\Documents\DocumentSearch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DatedActionRequest;
use App\Http\Requests\Documents\ListDocumentsRequest;
use App\Http\Requests\Sales\AllocateCreditNoteRequest;
use App\Http\Requests\Sales\CreditNoteRequest;
use App\Http\Requests\Sales\IssueCreditNoteRequest;
use App\Http\Resources\CreditNoteResource;
use App\Models\CreditNote;
use App\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Credit notes (FR-3.5).
 */
final class CreditNoteController extends Controller
{
    public function index(ListDocumentsRequest $request, DocumentSearch $search): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', CreditNote::class);

        $query = $search->apply(self::withSettlement(CreditNote::query())->with(['customer', 'invoice']), $request->validated(), [
            'date' => 'issue_date', 'party' => 'customer_id', 'posted' => 'issued', 'allocation' => 'credit_note_id', 'total' => 'total_minor',
        ]);

        return CreditNoteResource::collection($query->paginate($request->integer('per_page', 50)));
    }

    public function show(CreditNote $creditNote): CreditNoteResource
    {
        Gate::authorize('view', $creditNote);

        return $this->resource($creditNote);
    }

    public function store(CreditNoteRequest $request, SaveCreditNoteDraft $save): JsonResponse
    {
        Gate::authorize('create', CreditNote::class);

        return $this->resource($save->execute(null, $request->payload()))->response()->setStatusCode(201);
    }

    public function update(CreditNoteRequest $request, CreditNote $creditNote, SaveCreditNoteDraft $save): CreditNoteResource
    {
        Gate::authorize('update', $creditNote);

        return $this->resource($save->execute($creditNote, $request->payload()));
    }

    public function destroy(CreditNote $creditNote, DeleteDraftDocument $delete): Response
    {
        Gate::authorize('delete', $creditNote);

        $delete->execute($creditNote);

        return response()->noContent();
    }

    public function issue(IssueCreditNoteRequest $request, CreditNote $creditNote, IssueCreditNote $issue): CreditNoteResource
    {
        Gate::authorize('post', $creditNote);

        return $this->resource($issue->execute($creditNote, $request->boolean('allocate', true)));
    }

    public function void(DatedActionRequest $request, CreditNote $creditNote, VoidDocument $void): CreditNoteResource
    {
        Gate::authorize('post', $creditNote);

        $void->execute($creditNote, $request->actionDate());

        return $this->resource($creditNote);
    }

    public function allocate(AllocateCreditNoteRequest $request, CreditNote $creditNote, AllocateCreditNote $allocate): CreditNoteResource
    {
        Gate::authorize('post', $creditNote);

        $allocate->execute(
            $creditNote,
            Invoice::query()->findOrFail($request->integer('invoice_id')),
            $request->integer('amount'),
            $request->filled('date') ? CarbonImmutable::parse($request->string('date')->toString()) : null,
        );

        return $this->resource($creditNote);
    }

    private function resource(CreditNote $creditNote): CreditNoteResource
    {
        return new CreditNoteResource(self::withSettlement(CreditNote::query())
            ->with(['customer', 'invoice', 'lines.account', 'lines.taxRate', 'allocations.invoice'])
            ->findOrFail($creditNote->id));
    }

    /**
     * @param  Builder<CreditNote>  $query
     * @return Builder<CreditNote>
     */
    private static function withSettlement(Builder $query): Builder
    {
        return $query->withSum(['allocations as allocated_minor' => fn ($q) => $q->whereNull('reversed_at')], 'amount_minor');
    }
}
