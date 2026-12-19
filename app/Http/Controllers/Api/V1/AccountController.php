<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Accounts\CreateAccount;
use App\Actions\Accounts\DeleteAccount;
use App\Actions\Accounts\UpdateAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Accounts\AccountLedgerRequest;
use App\Http\Requests\Accounts\AccountRequest;
use App\Http\Requests\Accounts\ListAccountsRequest;
use App\Http\Resources\AccountResource;
use App\Http\Resources\LedgerLineResource;
use App\Ledger\Queries\AccountLedger;
use App\Ledger\Queries\AccountNode;
use App\Ledger\Queries\ChartOfAccounts;
use App\Models\Account;
use App\Support\Csv;
use App\Support\MoneyFormatter;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use RaviStack\Ledger\Account\AccountType;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-1 chart of accounts (SRS §7 /accounts).
 */
final class AccountController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ChartOfAccounts $chart,
    ) {}

    public function index(ListAccountsRequest $request): AnonymousResourceCollection|StreamedResponse
    {
        Gate::authorize('viewAny', Account::class);

        $asOf = $request->filled('as_of')
            ? CarbonImmutable::parse($request->string('as_of')->toString())
            : $this->context->today();

        $tree = $this->chart->tree($asOf);

        if ($request->input('export') === 'csv') {
            return $this->csv($tree, $asOf);
        }

        if ($request->input('format') === 'flat') {
            $nodes = array_map(
                fn (AccountNode $n): AccountNode => new AccountNode($n->account, $n->balance, $n->depth, $n->hasChildren, $n->isSystem),
                ChartOfAccounts::flatten($tree),
            );

            return AccountResource::collection($nodes)->additional(['meta' => ['as_of' => $asOf->format('Y-m-d')]]);
        }

        return AccountResource::collection($tree)->additional(['meta' => ['as_of' => $asOf->format('Y-m-d')]]);
    }

    public function store(AccountRequest $request, CreateAccount $create): JsonResponse
    {
        Gate::authorize('create', Account::class);

        $account = $create->execute(
            code: $request->string('code')->toString(),
            name: $request->string('name')->toString(),
            type: AccountType::from($request->string('type')->toString()),
            parentId: $request->filled('parent_id') ? $request->integer('parent_id') : null,
            subtype: $request->filled('subtype') ? $request->string('subtype')->toString() : null,
            currency: $request->filled('currency') ? $request->string('currency')->toString() : null,
            isPostable: $request->boolean('is_postable', true),
        );

        return $this->resource($account)->response()->setStatusCode(201);
    }

    public function update(AccountRequest $request, Account $account, UpdateAccount $update): AccountResource
    {
        Gate::authorize('update', $account);

        return $this->resource($update->execute($account, $request->changes()));
    }

    public function destroy(Account $account, DeleteAccount $delete): Response
    {
        Gate::authorize('delete', $account);

        $delete->execute($account);

        return response()->noContent();
    }

    public function ledger(AccountLedgerRequest $request, Account $account, AccountLedger $ledger): AnonymousResourceCollection
    {
        Gate::authorize('view', $account);

        $result = $ledger->between(
            $account,
            $request->filled('from') ? CarbonImmutable::parse($request->string('from')->toString()) : null,
            $request->filled('to') ? CarbonImmutable::parse($request->string('to')->toString()) : null,
            $request->integer('per_page', 100),
            $request->integer('page', 1),
        );

        return LedgerLineResource::collection($result['lines'])->additional(['meta' => [
            'account' => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type->value,
            ],
            'opening_balance' => MoneyFormatter::toArray($result['opening']),
            'closing_balance' => MoneyFormatter::toArray($result['closing']),
        ]]);
    }

    private function resource(Account $account): AccountResource
    {
        return new AccountResource($this->chart->node($account, $this->context->today()));
    }

    /**
     * @param  list<AccountNode>  $tree
     */
    private function csv(array $tree, CarbonImmutable $asOf): StreamedResponse
    {
        $codes = [];
        foreach (ChartOfAccounts::flatten($tree) as $node) {
            $codes[$node->account->id] = $node->account->code;
        }

        $rows = (function () use ($tree, $codes): iterable {
            foreach (ChartOfAccounts::flatten($tree) as $node) {
                $account = $node->account;
                yield [
                    $account->code,
                    $account->name,
                    $account->type->value,
                    $account->subtype,
                    $account->parent_id === null ? null : ($codes[$account->parent_id] ?? null),
                    $account->currency,
                    $node->postable() ? 'yes' : 'no',
                    $account->is_archived ? 'yes' : 'no',
                    $node->balance->toDecimalString(),
                ];
            }
        })();

        return Csv::download(
            'chart-of-accounts-'.$asOf->format('Y-m-d').'.csv',
            ['code', 'name', 'type', 'subtype', 'parent_code', 'currency', 'postable', 'archived', 'balance'],
            $rows,
        );
    }
}
