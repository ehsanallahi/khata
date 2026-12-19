<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Banking\DeleteBankRule;
use App\Actions\Banking\SaveBankRule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Banking\BankRuleRequest;
use App\Http\Resources\BankRuleResource;
use App\Models\BankRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Bank rules (FR-6.5). */
final class BankRuleController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', BankRule::class);

        return BankRuleResource::collection(
            BankRule::query()->with(['targetAccount', 'bankAccount'])->orderBy('priority')->orderBy('id')->paginate(200),
        );
    }

    public function store(BankRuleRequest $request, SaveBankRule $save): JsonResponse
    {
        Gate::authorize('create', BankRule::class);

        return (new BankRuleResource($save->execute(null, $request->validated())->load(['targetAccount', 'bankAccount'])))
            ->response()->setStatusCode(201);
    }

    public function update(BankRuleRequest $request, BankRule $bankRule, SaveBankRule $save): BankRuleResource
    {
        Gate::authorize('update', $bankRule);

        return new BankRuleResource($save->execute($bankRule, $request->validated())->load(['targetAccount', 'bankAccount']));
    }

    public function destroy(BankRule $bankRule, DeleteBankRule $delete): Response
    {
        Gate::authorize('delete', $bankRule);

        $delete->execute($bankRule);

        return response()->noContent();
    }
}
