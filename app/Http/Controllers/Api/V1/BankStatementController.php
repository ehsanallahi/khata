<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Banking\DeleteStatement;
use App\Actions\Banking\ImportStatement;
use App\Actions\Banking\PreviewStatement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Banking\StatementFileRequest;
use App\Http\Resources\BankStatementResource;
use App\Models\BankAccount;
use App\Models\BankStatement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Statement import (FR-6.1, FR-6.2): preview a CSV with a mapping, import it,
 * list a bank account's imports, and undo one nobody has worked on.
 */
final class BankStatementController extends Controller
{
    public function index(Request $request, BankAccount $bankAccount): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', BankStatement::class);

        return BankStatementResource::collection(
            BankStatement::query()
                ->where('bank_account_id', $bankAccount->id)
                ->with('bankAccount')
                ->orderByDesc('imported_at')
                ->orderByDesc('id')
                ->paginate(min(200, max(1, $request->integer('per_page', 50)))),
        );
    }

    public function preview(StatementFileRequest $request, BankAccount $bankAccount, PreviewStatement $preview): JsonResponse
    {
        Gate::authorize('create', BankStatement::class);

        return new JsonResponse(['data' => [
            'type' => 'statement-previews',
            'id' => (string) $bankAccount->id,
            'attributes' => $preview->execute($bankAccount, $request->content(), $request->mapping()),
        ]]);
    }

    public function store(StatementFileRequest $request, BankAccount $bankAccount, ImportStatement $import): JsonResponse
    {
        Gate::authorize('create', BankStatement::class);

        $statement = $import->execute($bankAccount, $request->content(), $request->filename(), (array) $request->mapping());

        return (new BankStatementResource($statement->load('bankAccount')))->response()->setStatusCode(201);
    }

    public function destroy(BankStatement $bankStatement, DeleteStatement $delete): Response
    {
        Gate::authorize('delete', $bankStatement);

        $delete->execute($bankStatement);

        return response()->noContent();
    }
}
