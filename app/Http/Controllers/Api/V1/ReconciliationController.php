<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Banking\DeleteReconciliation;
use App\Actions\Banking\FinaliseReconciliation;
use App\Actions\Banking\StartReconciliation;
use App\Actions\Banking\UnlockReconciliation;
use App\Actions\Banking\UpdateReconciliation;
use App\Banking\ReconciliationWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Banking\ReconciliationRequest;
use App\Http\Requests\Banking\WorkspaceRequest;
use App\Http\Resources\ReconciliationResource;
use App\Http\Resources\ReconciliationWorkspaceResource;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\Reconciliation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Reconciliation (FR-6.3 to FR-6.7): the workspace, and a reconciliation's
 * life from start to finalise, with unlock for owners.
 */
final class ReconciliationController extends Controller
{
    public function workspace(WorkspaceRequest $request, BankAccount $bankAccount, ReconciliationWorkspace $workspace): ReconciliationWorkspaceResource
    {
        Gate::authorize('viewAny', Reconciliation::class);

        $statement = $request->filled('statement') ? BankStatement::query()->findOrFail($request->integer('statement')) : null;

        return new ReconciliationWorkspaceResource($workspace->build($bankAccount, $statement));
    }

    public function index(Request $request, BankAccount $bankAccount): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Reconciliation::class);

        return ReconciliationResource::collection(
            Reconciliation::query()
                ->where('bank_account_id', $bankAccount->id)
                ->with('bankAccount')
                ->orderByDesc('statement_date')
                ->paginate(min(200, max(1, $request->integer('per_page', 50)))),
        );
    }

    public function show(Reconciliation $reconciliation): ReconciliationResource
    {
        Gate::authorize('view', $reconciliation);

        return new ReconciliationResource($reconciliation->load([
            'bankAccount',
            'lines' => fn ($q) => $q->with('activeMatches')->orderBy('transaction_date')->orderBy('id'),
        ]));
    }

    public function store(ReconciliationRequest $request, BankAccount $bankAccount, StartReconciliation $start): JsonResponse
    {
        Gate::authorize('create', Reconciliation::class);

        $reconciliation = $start->execute($bankAccount, $request->statementDate() ?? throw new \LogicException('validated'), (int) $request->closingBalance());

        return (new ReconciliationResource($reconciliation->load('bankAccount')))->response()->setStatusCode(201);
    }

    public function update(ReconciliationRequest $request, Reconciliation $reconciliation, UpdateReconciliation $update): ReconciliationResource
    {
        Gate::authorize('update', $reconciliation);

        return new ReconciliationResource($update->execute($reconciliation, $request->statementDate(), $request->closingBalance())->load('bankAccount'));
    }

    public function destroy(Reconciliation $reconciliation, DeleteReconciliation $delete): Response
    {
        Gate::authorize('delete', $reconciliation);

        $delete->execute($reconciliation);

        return response()->noContent();
    }

    public function finalise(Reconciliation $reconciliation, FinaliseReconciliation $finalise): ReconciliationResource
    {
        Gate::authorize('post', $reconciliation);

        return new ReconciliationResource($finalise->execute($reconciliation)->load('bankAccount'));
    }

    public function unlock(Reconciliation $reconciliation, UnlockReconciliation $unlock): ReconciliationResource
    {
        Gate::authorize('unlock', $reconciliation);

        return new ReconciliationResource($unlock->execute($reconciliation)->load('bankAccount'));
    }
}
