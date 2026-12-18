<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Journal\CreateDraftEntry;
use App\Actions\Journal\DeleteDraftEntry;
use App\Actions\Journal\PostDraftEntry;
use App\Actions\Journal\ReverseJournalEntry;
use App\Actions\Journal\UpdateDraftEntry;
use App\Http\Controllers\Controller;
use App\Http\Requests\Journal\JournalEntryRequest;
use App\Http\Requests\Journal\ListJournalEntriesRequest;
use App\Http\Requests\Journal\ReverseJournalEntryRequest;
use App\Http\Resources\JournalEntryResource;
use App\Ledger\EntryInput;
use App\Models\JournalEntry;
use App\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use RaviStack\Ledger\Money\Currency;

/**
 * FR-2 journal endpoints (SRS §7). There is deliberately no route that
 * updates a posted entry: PATCH and DELETE answer 422 entry_not_draft.
 */
final class JournalEntryController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(ListJournalEntriesRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', JournalEntry::class);

        $sort = $request->string('sort', '-entry_date')->toString();

        $entries = JournalEntry::query()
            ->with(['lines.account', 'reversal'])
            ->when($request->filled('from'), fn (Builder $q) => $q->where('entry_date', '>=', $request->string('from')->toString()))
            ->when($request->filled('to'), fn (Builder $q) => $q->where('entry_date', '<=', $request->string('to')->toString()))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('source'), fn (Builder $q) => $q->where('source_type', $request->string('source')->toString()))
            ->when($request->filled('account'), fn (Builder $q) => $q->whereHas('lines', fn (Builder $l) => $l->where('account_id', $request->integer('account'))))
            ->when($request->filled('q'), function (Builder $q) use ($request): void {
                $term = '%'.addcslashes($request->string('q')->toString(), '%_\\').'%';
                $q->where(fn (Builder $w) => $w->whereLike('description', $term)->orWhereLike('reference', $term));
            })
            ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy('id', 'desc')
            ->paginate($request->integer('per_page', 50));

        return JournalEntryResource::collection($entries);
    }

    public function show(JournalEntry $journalEntry): JournalEntryResource
    {
        Gate::authorize('view', $journalEntry);

        return $this->resource($journalEntry);
    }

    public function store(JournalEntryRequest $request, CreateDraftEntry $create): JsonResponse
    {
        Gate::authorize('create', JournalEntry::class);

        $entry = $create->execute(EntryInput::toEntry($request->validated(), $this->baseCurrency()));

        return $this->resource($entry)->response()->setStatusCode(201);
    }

    public function update(JournalEntryRequest $request, JournalEntry $journalEntry, UpdateDraftEntry $update): JournalEntryResource
    {
        Gate::authorize('update', $journalEntry);

        $entry = $update->execute($journalEntry, EntryInput::toEntry($request->validated(), $this->baseCurrency()));

        return $this->resource($entry);
    }

    public function destroy(JournalEntry $journalEntry, DeleteDraftEntry $delete): Response
    {
        Gate::authorize('delete', $journalEntry);

        $delete->execute($journalEntry);

        return response()->noContent();
    }

    public function post(JournalEntry $journalEntry, PostDraftEntry $post): JournalEntryResource
    {
        Gate::authorize('post', $journalEntry);

        return $this->resource($post->execute($journalEntry));
    }

    public function reverse(ReverseJournalEntryRequest $request, JournalEntry $journalEntry, ReverseJournalEntry $reverse): JsonResponse
    {
        Gate::authorize('reverse', $journalEntry);

        $reversal = $reverse->execute(
            $journalEntry,
            $request->filled('date') ? new DateTimeImmutable($request->string('date')->toString()) : null,
            $request->filled('description') ? $request->string('description')->toString() : null,
        );

        return $this->resource($reversal)->response()->setStatusCode(201);
    }

    private function resource(JournalEntry $entry): JournalEntryResource
    {
        return new JournalEntryResource($entry->load(['lines.account', 'reversal']));
    }

    private function baseCurrency(): Currency
    {
        return new Currency($this->context->tenant()->base_currency);
    }
}
