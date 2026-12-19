<?php

declare(strict_types=1);

use App\Actions\Banking\FinaliseReconciliation;
use App\Actions\Banking\MatchStatementLine;
use App\Actions\Banking\StartReconciliation;
use App\Actions\Banking\UnlockReconciliation;
use App\Actions\Banking\UnmatchStatementLine;
use App\Actions\Payments\ReversePayment;
use App\Exceptions\EntryMatched;
use App\Exceptions\EntryReconciled;
use App\Exceptions\ReconciliationNotLatest;
use App\Exceptions\ReconciliationOpen;
use App\Exceptions\StatementLineReconciled;
use App\Models\BankMatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Banking\BankingFixtures;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->bank = SalesFixtures::bank();
});

it('unlocks only the latest finalised reconciliation and preserves matched reversal guards', function (): void {
    $customer = SalesFixtures::customer();
    $inv1 = SalesFixtures::issuedInvoice($customer, [[100_00]], '2026-07-01');
    $inv2 = SalesFixtures::issuedInvoice($customer, [[200_00]], '2026-08-01');
    $pay1 = SalesFixtures::received($customer, 100_00, [['document_id' => $inv1->id, 'amount' => 100_00]], '2026-07-05');
    $pay2 = SalesFixtures::received($customer, 200_00, [['document_id' => $inv2->id, 'amount' => 200_00]], '2026-08-05');

    $julyStmt = BankingFixtures::import($this->bank, [['2026-07-06', 'PAY 1', '', '100.00', '100.00']], 'july.csv');
    $julyLine = BankingFixtures::line($julyStmt);
    app(MatchStatementLine::class)->execute($julyLine, [BankingFixtures::bankLine((int) $pay1->journal_entry_id, $this->bank)]);

    // Matched but not yet finalised: reversal is blocked by EntryMatched.
    expect(fn () => app(ReversePayment::class)->execute($pay1))->toThrow(EntryMatched::class);

    $julyRec = app(StartReconciliation::class)->execute($this->bank, CarbonImmutable::parse('2026-07-31'), 100_00);
    $julyRec = app(FinaliseReconciliation::class)->execute($julyRec);

    $augRec = app(StartReconciliation::class)->execute($this->bank, CarbonImmutable::parse('2026-08-31'), 300_00);

    // Finalised: reversal is blocked by EntryReconciled, line cannot be unmatched,
    // and July cannot be unlocked while August is open.
    expect(fn () => app(ReversePayment::class)->execute($pay1))->toThrow(EntryReconciled::class)
        ->and(fn () => app(UnmatchStatementLine::class)->execute($julyLine->fresh()))->toThrow(StatementLineReconciled::class)
        ->and(fn () => app(UnlockReconciliation::class)->execute($julyRec->fresh()))->toThrow(ReconciliationOpen::class);

    $augStmt = BankingFixtures::import($this->bank, [['2026-08-06', 'PAY 2', '', '200.00', '300.00']], 'aug.csv');
    $augLine = BankingFixtures::line($augStmt);
    app(MatchStatementLine::class)->execute($augLine, [BankingFixtures::bankLine((int) $pay2->journal_entry_id, $this->bank)]);
    $augRec = app(FinaliseReconciliation::class)->execute($augRec);

    // July is no longer the latest finalised reconciliation.
    expect(fn () => app(UnlockReconciliation::class)->execute($julyRec->fresh()))
        ->toThrow(ReconciliationNotLatest::class);

    // Unlock August, unmatch, re-match, and re-finalise.
    app(UnlockReconciliation::class)->execute($augRec->fresh());
    expect($this->bank->fresh()?->last_reconciled_on?->format('Y-m-d'))->toBe('2026-07-31');

    app(UnmatchStatementLine::class)->execute($augLine->fresh());
    app(MatchStatementLine::class)->execute($augLine->fresh(), [BankingFixtures::bankLine((int) $pay2->journal_entry_id, $this->bank)]);
    app(FinaliseReconciliation::class)->execute($augRec->fresh());
    expect($this->bank->fresh()?->last_reconciled_on?->format('Y-m-d'))->toBe('2026-08-31');
});

it('enforces banking invariants in the database against raw SQL', function (): void {
    $customer = SalesFixtures::customer();
    $inv = SalesFixtures::issuedInvoice($customer, [[100_00]], '2026-07-01');
    $pay = SalesFixtures::received($customer, 100_00, [['document_id' => $inv->id, 'amount' => 100_00]], '2026-07-05');

    $stmt = BankingFixtures::import($this->bank, [['2026-07-06', 'PAY 1', '', '100.00', '100.00']]);
    $line = BankingFixtures::line($stmt);
    app(MatchStatementLine::class)->execute($line, [BankingFixtures::bankLine((int) $pay->journal_entry_id, $this->bank)]);

    $match = BankMatch::query()->where('bank_statement_line_id', $line->id)->firstOrFail();

    expect(fn () => DB::transaction(fn () => DB::table('bank_matches')->where('id', $match->id)->delete()))
        ->toThrow(QueryException::class, 'match_immutable');

    expect(fn () => DB::transaction(fn () => DB::table('bank_statement_lines')->where('id', $line->id)->update(['amount_minor' => 99_00])))
        ->toThrow(QueryException::class, 'statement_line_immutable');

    $rec = app(StartReconciliation::class)->execute($this->bank, CarbonImmutable::parse('2026-07-31'), 100_00);
    app(FinaliseReconciliation::class)->execute($rec);

    expect(fn () => DB::transaction(fn () => DB::table('reconciliations')->where('id', $rec->id)->delete()))
        ->toThrow(QueryException::class, 'reconciliation_finalised');

    expect(fn () => DB::transaction(fn () => DB::table('bank_statement_lines')->where('id', $line->id)->update(['reconciliation_id' => null])))
        ->toThrow(QueryException::class, 'statement_line_reconciled');
});
