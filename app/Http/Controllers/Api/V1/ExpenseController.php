<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Documents\VoidDocument;
use App\Actions\Purchases\RecordExpense;
use App\Documents\DocumentSearch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DatedActionRequest;
use App\Http\Requests\Documents\ListDocumentsRequest;
use App\Http\Requests\Purchases\ExpenseRequest;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Expenses (FR-4.2): posted on creation, so there is no update or delete,
 * only void.
 */
final class ExpenseController extends Controller
{
    public function index(ListDocumentsRequest $request, DocumentSearch $search): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Expense::class);

        $query = $search->apply(Expense::query()->with(['vendor', 'bankAccount']), $request->validated(), [
            'date' => 'expense_date', 'party' => 'vendor_id', 'posted' => 'posted', 'allocation' => null, 'total' => 'total_minor',
        ]);

        return ExpenseResource::collection($query->paginate($request->integer('per_page', 50)));
    }

    public function show(Expense $expense): ExpenseResource
    {
        Gate::authorize('view', $expense);

        return $this->resource($expense);
    }

    public function store(ExpenseRequest $request, RecordExpense $record): JsonResponse
    {
        Gate::authorize('create', Expense::class);

        return $this->resource($record->execute($request->payload()))->response()->setStatusCode(201);
    }

    public function void(DatedActionRequest $request, Expense $expense, VoidDocument $void): ExpenseResource
    {
        Gate::authorize('post', $expense);

        $void->execute($expense, $request->actionDate());

        return $this->resource($expense);
    }

    private function resource(Expense $expense): ExpenseResource
    {
        return new ExpenseResource(Expense::query()
            ->with(['vendor', 'bankAccount', 'lines.account', 'lines.taxRate', 'attachments'])
            ->findOrFail($expense->id));
    }
}
