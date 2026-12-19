<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\BankAccounts\SaveBankAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\BankAccounts\BankAccountRequest;
use App\Http\Requests\Documents\ListPartiesRequest;
use App\Http\Resources\BankAccountResource;
use App\Models\BankAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class BankAccountController extends Controller
{
    public function index(ListPartiesRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', BankAccount::class);

        $query = BankAccount::query()->with('account')->orderBy('name')->orderBy('id');

        if ($request->has('archived')) {
            $query->where('is_archived', $request->boolean('archived'));
        }

        return BankAccountResource::collection($query->paginate($request->integer('per_page', 100)));
    }

    public function store(BankAccountRequest $request, SaveBankAccount $save): JsonResponse
    {
        Gate::authorize('create', BankAccount::class);

        return (new BankAccountResource($save->execute(null, $request->validated())->load('account')))->response()->setStatusCode(201);
    }

    public function update(BankAccountRequest $request, BankAccount $bankAccount, SaveBankAccount $save): BankAccountResource
    {
        Gate::authorize('update', $bankAccount);

        return new BankAccountResource($save->execute($bankAccount, $request->validated())->load('account'));
    }
}
