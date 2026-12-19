<?php

declare(strict_types=1);

use App\Actions\Documents\VoidDocument;
use App\Actions\Payments\ReversePayment;
use App\Actions\Sales\AllocateCreditNote;
use App\Actions\Sales\IssueCreditNote;
use App\Actions\Sales\SaveCreditNoteDraft;
use App\Documents\Settlement;
use App\Exceptions\DomainRuleViolation;
use App\Ledger\BalanceRebuilder;
use App\Ledger\Queries\TrialBalance;
use App\Models\Account;
use App\Models\BankStatementLine;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reconciliation;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoDataset;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Account\AccountType;
use Tests\Support\Ledger\RandomLedger;

/*
| SRS §9 invariant tests 2, 3 and 4 on the full demo seeder (§6), with the
| shape §6 asks for. One test, because seeding takes about half a minute:
|
|  2. The trial balance nets to exactly zero after seeding, and again after a
|     hundred random reversals, voids and credit notes.
|  3. assets = liabilities + equity + income − expenses at every month end
|     of the seeded year.
|  4. account_period_balances matches the journal.
|
| Seeded as of a fixed day so the run is reproducible; the random corrections
| print their seed, and LEDGER_SEED=<n> replays one.
*/

it('builds the demo tenant, and the ledger invariants hold on it before and after a hundred corrections', function (): void {
    $today = CarbonImmutable::parse('2026-12-20');
    CarbonImmutable::setTestNow($today->setTime(12, 0));

    // The whole dataset goes into one test transaction, so the tables grow
    // from empty to tens of thousands of rows. After earlier tests, autovacuum
    // records them as empty, and plans made on that belief scan sequentially:
    // the test took over 13 minutes in the full suite against under 3 alone.
    // Planning each trigger call afresh keeps the seed fast, and ANALYZE
    // afterwards (it sees this transaction's rows) does the same for the
    // checks. Test-only: a real seed commits after each action.
    DB::statement('set local plan_cache_mode = force_custom_plan');

    $tenant = DemoDataset::seed($today);
    DB::statement('analyze');
    expect($tenant)->toBeInstanceOf(Tenant::class)
        ->and(DemoDataset::seed($today))->toBeNull(); // seeding twice changes nothing

    app(TenantContext::class)->runAs($tenant, function () use ($today, $tenant): void {
        // ── §6 shape ────────────────────────────────────────────────────────
        $eur = Customer::query()->where('currency', 'EUR')->firstOrFail();
        $fx = Account::query()->where('subtype', 'fx_gain_loss')->firstOrFail()->balanceAsOf($today)->amount;

        expect(Customer::query()->count())->toBe(40)
            ->and(Invoice::query()->count())->toBe(300)
            ->and(Invoice::query()->distinct()->pluck('status')->map(fn ($s) => $s->value)->sort()->values()->all())->toBe(['draft', 'issued', 'void'])
            ->and(DB::table('bills')->count())->toBe(200)
            ->and(Payment::query()->where('customer_id', $eur->id)->whereNotNull('bank_currency')->exists())->toBeTrue()
            ->and($fx)->toBeLessThan(0) // credit: a realised FX gain
            ->and(Reconciliation::query()->where('status', 'finalised')->count())->toBe(1)
            ->and(BankStatementLine::query()->whereNotNull('reconciliation_id')->count())->toBeGreaterThan(10)
            ->and(BankStatementLine::query()->where('status', 'unmatched')->count())->toBeGreaterThan(10)
            ->and(DB::table('fiscal_years')->where('status', 'closed')->count())->toBe(1);

        // ── 3. The accounting equation at every month end ──────────────────
        $accounts = Account::query()->get();
        for ($monthEnd = $today->startOfMonth()->subMonths(11)->endOfMonth(); $monthEnd->lte($today->endOfMonth()); $monthEnd = $monthEnd->addDay()->endOfMonth()) {
            $byType = array_fill_keys(array_map(fn (AccountType $t): string => $t->value, AccountType::cases()), 0);
            foreach ($accounts as $account) {
                $byType[$account->type->value] += $account->normalBalanceAsOf($monthEnd)->amount;
            }
            expect($byType['asset'])->toBe($byType['liability'] + $byType['equity'] + $byType['income'] - $byType['expense'], "month end {$monthEnd->format('Y-m-d')}");
        }

        // ── 2. The trial balance nets to zero ──────────────────────────────
        $trialBalance = app(TrialBalance::class);
        $before = $trialBalance->between(null, $today->endOfYear());
        expect($before['total_net']->amount)->toBe(0)
            ->and($before['total_debit']->amount)->toBeGreaterThan(0);

        // ── 4. The balance cache matches the journal ───────────────────────
        expect(app(BalanceRebuilder::class)->drift($tenant->id))->toBe([]);

        // A hundred random corrections, dated in the open current month.
        $seed = RandomLedger::seed();
        mt_srand($seed);
        $on = $today->subDay();
        $made = 0;
        // Candidates the rules allow, so most attempts succeed: invoices with
        // nothing allocated can be voided; payments not cleared in the
        // finalised reconciliation can be reversed.
        $issued = Invoice::query()->where('status', 'issued')->orderBy('id')->get();
        $voidable = $issued->filter(fn (Invoice $i): bool => ! DB::table('allocations')->where('invoice_id', $i->id)->whereNull('reversed_at')->exists())->values()->all();
        $invoices = $issued->all();
        $cleared = DB::table('bank_matches')->join('journal_lines', 'journal_lines.id', '=', 'bank_matches.journal_line_id')->pluck('journal_lines.journal_entry_id')->all();
        $payments = Payment::query()->where('status', 'posted')->whereNotIn('journal_entry_id', $cleared)->orderBy('id')->get()->all();

        for ($attempt = 0; $made < 100 && $attempt < 500; $attempt++) {
            try {
                match (mt_rand(1, 3)) {
                    1 => (function () use (&$payments, $on): void {
                        if ($payments === []) {
                            throw new RuntimeException('no reversible payment left');
                        }
                        $payment = array_splice($payments, mt_rand(0, count($payments) - 1), 1)[0];
                        app(ReversePayment::class)->execute($payment, $on);
                    })(),
                    2 => (function () use (&$voidable, $on): void {
                        if ($voidable === []) {
                            throw new RuntimeException('no voidable invoice left');
                        }
                        $invoice = array_splice($voidable, mt_rand(0, count($voidable) - 1), 1)[0]->fresh();
                        app(VoidDocument::class)->execute($invoice, $on);
                    })(),
                    3 => (function () use ($invoices, $on): void {
                        $invoice = $invoices[mt_rand(0, count($invoices) - 1)]->fresh();
                        $open = Settlement::open($invoice);
                        if ($open < 2) {
                            throw new RuntimeException('nothing open to credit');
                        }
                        $line = $invoice->lines()->firstOrFail();
                        $credit = app(IssueCreditNote::class)->execute(app(SaveCreditNoteDraft::class)->execute(null, [
                            'customer_id' => $invoice->customer_id,
                            'invoice_id' => $invoice->id,
                            'issue_date' => $on->format('Y-m-d'),
                            'lines' => [['description' => 'Goodwill credit', 'quantity' => '1', 'unit_price' => intdiv($open, 2), 'account_id' => $line->account_id]],
                        ]));
                        app(AllocateCreditNote::class)->execute($credit, $invoice, min(Settlement::open($invoice), Settlement::unallocated($credit)), $on);
                    })(),
                };
                $made++;
            } catch (DomainRuleViolation|RuntimeException) {
                // Refused by a business rule (a cleared payment, an invoice with
                // allocations, nothing open): pick another. Refusals are the
                // rules working, not a failure of the invariant.
            }
        }

        $after = $trialBalance->between(null, $today->endOfYear());

        expect($made)->toBe(100, "seed {$seed}")
            ->and($after['total_net']->amount)->toBe(0, "seed {$seed}")
            ->and($after['total_debit']->amount)->toBeGreaterThan($before['total_debit']->amount)
            ->and(app(BalanceRebuilder::class)->drift($tenant->id))->toBe([], "seed {$seed}");
    });
})->group('invariants', 'slow');
