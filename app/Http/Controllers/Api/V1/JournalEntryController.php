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
use App\Ledger\Queries\JournalSearch;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Support\Csv;
use App\Tenancy\TenantContext;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-2 journal endpoints (SRS §7). There is deliberately no route that
 * updates a posted entry: PATCH and DELETE answer 422 entry_not_draft.
 */
final class JournalEntryController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(ListJournalEntriesRequest $request, JournalSearch $search): AnonymousResourceCollection|StreamedResponse
    {
        Gate::authorize('viewAny', JournalEntry::class);

        $query = $search->query($request->filters())->with(['lines.account', 'reversal']);

        if ($request->input('export') === 'csv') {
            return $this->csv($query);
        }

        return JournalEntryResource::collection($query->paginate($request->integer('per_page', 50)));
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

    /**
     * One row per line, base currency, in the list's order (FR-2.4).
     *
     * @param  Builder<JournalEntry>  $query
     */
    private function csv(Builder $query): StreamedResponse
    {
        $base = $this->baseCurrency();

        $rows = (function () use ($query, $base): iterable {
            foreach ($query->lazy(200) as $entry) {
                foreach ($entry->lines as $line) {
                    /** @var JournalLine $line */
                    yield [
                        $entry->entry_number,
                        $entry->entry_date->format('Y-m-d'),
                        $entry->status->value,
                        $entry->description,
                        $entry->reference,
                        $entry->sourceLabel(),
                        $line->account?->code,
                        $line->account?->name,
                        Money::of($line->base_debit_minor, $base)->toDecimalString(),
                        Money::of($line->base_credit_minor, $base)->toDecimalString(),
                        $line->memo,
                    ];
                }
            }
        })();

        return Csv::download(
            'journal-'.$this->context->today()->format('Y-m-d').'.csv',
            ['entry_number', 'entry_date', 'status', 'description', 'reference', 'source', 'account_code', 'account_name', 'debit', 'credit', 'memo'],
            $rows,
        );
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
