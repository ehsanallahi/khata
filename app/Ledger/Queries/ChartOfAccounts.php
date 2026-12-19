<?php

declare(strict_types=1);

namespace App\Ledger\Queries;

use App\Ledger\ChartTemplate;
use App\Models\Account;
use App\Tenancy\TenantContext;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use RaviStack\Ledger\Account\Side;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;

/**
 * FR-1.5: the chart as a tree, each account with its balance as of a date.
 * Balances come from posted journal lines in one grouped query and roll up
 * to parents. Children share their parent's type, so the roll-up never
 * mixes a debit-normal account into a credit-normal one.
 */
final readonly class ChartOfAccounts
{
    public function __construct(private TenantContext $context) {}

    /**
     * @return list<AccountNode> the root accounts, each with its subtree
     */
    public function tree(DateTimeInterface $asOf): array
    {
        $accounts = Account::query()->orderBy('code')->get();
        $nets = $this->netsAsOf($asOf);
        $currency = new Currency($this->context->tenant()->base_currency);

        /** @var array<int, list<Account>> $childrenOf */
        $childrenOf = [];
        $ids = [];
        foreach ($accounts as $account) {
            $ids[$account->id] = true;
        }

        $roots = [];
        foreach ($accounts as $account) {
            if ($account->parent_id !== null && isset($ids[$account->parent_id])) {
                $childrenOf[$account->parent_id][] = $account;
            } else {
                $roots[] = $account;
            }
        }

        $build = function (Account $account, int $depth) use (&$build, $childrenOf, $nets, $currency): array {
            $children = [];
            // Debit-positive net of this account and everything below it.
            $net = Money::of($nets[$account->id] ?? 0, $currency);

            foreach ($childrenOf[$account->id] ?? [] as $child) {
                [$node, $childNet] = $build($child, $depth + 1);
                $children[] = $node;
                $net = $net->add($childNet);
            }

            $node = new AccountNode(
                $account,
                $account->type->normalSide() === Side::Debit ? $net : $net->negate(),
                $depth,
                $children !== [],
                in_array($account->subtype, ChartTemplate::SYSTEM_SUBTYPES, true),
                $children,
            );

            return [$node, $net];
        };

        return array_map(fn (Account $root): AccountNode => $build($root, 0)[0], $roots);
    }

    /**
     * The tree flattened depth-first: parents first, children in code order.
     *
     * @param  list<AccountNode>  $nodes
     * @return list<AccountNode>
     */
    public static function flatten(array $nodes): array
    {
        $flat = [];

        foreach ($nodes as $node) {
            $flat[] = $node;
            array_push($flat, ...self::flatten($node->children ?? []));
        }

        return $flat;
    }

    /**
     * One account's node, without its subtree.
     */
    public function node(Account $account, DateTimeInterface $asOf): AccountNode
    {
        foreach (self::flatten($this->tree($asOf)) as $node) {
            if ($node->account->id === $account->id) {
                return new AccountNode($node->account, $node->balance, $node->depth, $node->hasChildren, $node->isSystem);
            }
        }

        throw new LogicException("Account {$account->id} is not in the current tenant's chart.");
    }

    /**
     * @return array<int, int> account id → debit-positive base net
     */
    private function netsAsOf(DateTimeInterface $asOf): array
    {
        $rows = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.tenant_id', $this->context->id())
            ->where('e.status', 'posted')
            ->where('e.entry_date', '<=', $asOf->format('Y-m-d'))
            ->groupBy('l.account_id')
            ->get(['l.account_id', DB::raw('sum(l.base_debit_minor - l.base_credit_minor) as net')]);

        $nets = [];
        foreach ($rows as $row) {
            /** @var object{account_id: int|string, net: int|string} $row */
            $nets[(int) $row->account_id] = (int) $row->net;
        }

        return $nets;
    }
}
