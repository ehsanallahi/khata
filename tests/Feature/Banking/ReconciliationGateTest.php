<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\Banking\BankingFixtures;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

/*
| Phase 5 gate (SRS §10): a statement reconciles to zero difference end to
| end, through HTTP.
|
| The ledger: four receipts, one vendor payment. The bank statement: the
| first receipt, two receipts banked as one deposit (many-to-one), the
| vendor payment, a receipt less a $5 fee (a split), a bank correction pair
| (excluded), and a monthly fee a bank rule categorises. Then: finalise at
| zero, the balance cache matches the journal, a re-import adds nothing,
| and a cleared payment can no longer be reversed.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->as = fn () => $this->actingAsMember($this->owner, $this->tenant);
    $this->bank = SalesFixtures::bank();
});

it('reconciles a statement to zero difference end to end', function (): void {
    $acme = SalesFixtures::customer();
    $supplier = SalesFixtures::vendor();

    $inv1 = SalesFixtures::issuedInvoice($acme, [[100_00]], '2026-07-01');
    $inv2 = SalesFixtures::issuedInvoice($acme, [[250_00]], '2026-07-02');
    $inv3 = SalesFixtures::issuedInvoice($acme, [[150_00]], '2026-07-02');
    $inv4 = SalesFixtures::issuedInvoice($acme, [[500_00]], '2026-07-03');
    $bill = SalesFixtures::approvedBill($supplier, 80_00, '2026-07-04');

    $pay1 = SalesFixtures::received($acme, 100_00, [['document_id' => $inv1->id, 'amount' => 100_00]], '2026-07-05');
    $pay2 = SalesFixtures::received($acme, 250_00, [['document_id' => $inv2->id, 'amount' => 250_00]], '2026-07-10');
    $pay3 = SalesFixtures::received($acme, 150_00, [['document_id' => $inv3->id, 'amount' => 150_00]], '2026-07-10');
    $pay4 = SalesFixtures::made($supplier, 80_00, [['document_id' => $bill->id, 'amount' => 80_00]], '2026-07-12');
    $pay5 = SalesFixtures::received($acme, 500_00, [['document_id' => $inv4->id, 'amount' => 500_00]], '2026-07-15');

    $bankLine = fn ($payment): int => BankingFixtures::bankLine((int) $payment->journal_entry_id, $this->bank);

    $csv = BankingFixtures::csv([
        ['2026-07-06', 'ACME LTD PAY-00001', 'FT001', '100.00', '100.00'],
        ['2026-07-11', 'DEPOSIT ACME LTD', 'FT002', '400.00', '500.00'],
        ['2026-07-13', 'OFFICE SUPPLIES CO', 'DD003', '-80.00', '420.00'],
        ['2026-07-16', 'ACME LTD PAY-00005', 'FT004', '495.00', '915.00'],
        ['2026-07-20', 'BANK CORRECTION', '', '10.00', '925.00'],
        ['2026-07-20', 'BANK CORRECTION', '', '-10.00', '915.00'],
        ['2026-07-31', 'MONTHLY ACCOUNT FEE', '', '-12.00', '903.00'],
    ]);
    $file = fn () => UploadedFile::fake()->createWithContent('july.csv', $csv);

    // 1. Preview: the columns are guessed from the header.
    ($this->as)()->post("/api/v1/bank-accounts/{$this->bank->id}/statements/preview", ['file' => $file()], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.attributes.mapping_source', 'guessed')
        ->assertJsonPath('data.attributes.mapping', BankingFixtures::MAPPING)
        ->assertJsonPath('data.attributes.total', 7)
        ->assertJsonPath('data.attributes.duplicates', 0)
        ->assertJsonPath('data.attributes.rows.2.amount', -80_00);

    // 2. Import.
    $statementId = ($this->as)()->post("/api/v1/bank-accounts/{$this->bank->id}/statements", ['file' => $file(), 'mapping' => BankingFixtures::MAPPING], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.attributes.line_count', 7)
        ->assertJsonPath('data.attributes.skipped_count', 0)
        ->assertJsonPath('data.attributes.closing_balance.amount', 903_00)
        ->json('data.id');

    // 3. A bank rule for the monthly fee.
    $ruleId = ($this->as)()->postJson('/api/v1/bank-rules', [
        'name' => 'Monthly fee',
        'match_field' => 'description',
        'match_operator' => 'contains',
        'match_value' => 'account fee',
        'target_account_id' => LedgerFixtures::account('5600'),
        'set_description' => 'Bank account fee',
    ])->assertCreated()->json('data.id');
    $ruleId = (int) $ruleId;

    // 4. The workspace offers the statement's figures and the rule's proposal.
    $workspace = ($this->as)()->getJson("/api/v1/bank-accounts/{$this->bank->id}/reconciliation?statement={$statementId}")
        ->assertOk()
        ->assertJsonPath('data.attributes.reconciliation', null)
        ->assertJsonPath('data.attributes.statement_date', '2026-07-31')
        ->assertJsonPath('data.attributes.summary.closing.amount', 903_00)
        ->assertJsonPath('data.attributes.summary.difference.amount', 903_00)
        ->assertJsonPath('data.attributes.summary.unmatched', 7)
        ->assertJsonPath('data.attributes.summary.ledger_balance.amount', 920_00)
        ->assertJsonPath('data.attributes.lines.6.proposal.rule_id', $ruleId)
        ->assertJsonCount(5, 'data.attributes.candidates')
        ->json('data.attributes');
    $lines = array_column($workspace['lines'], 'id');

    // 5. Start the reconciliation.
    $reconciliationId = ($this->as)()->postJson("/api/v1/bank-accounts/{$this->bank->id}/reconciliations", [
        'statement_date' => '2026-07-31',
        'closing_balance' => 903_00,
    ])->assertCreated()
        ->assertJsonPath('data.attributes.opening_balance.amount', 0)
        ->json('data.id');

    // 6. One-to-one: the top suggestion is the first receipt, with high confidence.
    ($this->as)()->getJson("/api/v1/bank-statement-lines/{$lines[0]}/suggestions")
        ->assertOk()
        ->assertJsonPath('data.attributes.suggestions.0.journal_line_ids', [$bankLine($pay1)])
        ->assertJsonPath('data.attributes.suggestions.0.confidence', 'high');
    ($this->as)()->postJson("/api/v1/bank-statement-lines/{$lines[0]}/match", ['journal_line_ids' => [$bankLine($pay1)]])
        ->assertOk()
        ->assertJsonPath('data.attributes.status', 'matched');

    // 7. Many-to-one: the deposit is two receipts, suggested as a pair.
    $pair = [$bankLine($pay2), $bankLine($pay3)];
    sort($pair);
    ($this->as)()->getJson("/api/v1/bank-statement-lines/{$lines[1]}/suggestions")
        ->assertJsonPath('data.attributes.suggestions.0.journal_line_ids', $pair);
    ($this->as)()->postJson("/api/v1/bank-statement-lines/{$lines[1]}/match", ['journal_line_ids' => $pair])->assertOk();

    // 8. The vendor payment.
    ($this->as)()->postJson("/api/v1/bank-statement-lines/{$lines[2]}/match", ['journal_line_ids' => [$bankLine($pay4)]])->assertOk();

    // 9. Split: the $500 receipt arrived as $495; the $5 goes to bank charges.
    ($this->as)()->postJson("/api/v1/bank-statement-lines/{$lines[3]}/match", ['journal_line_ids' => [$bankLine($pay5)]])
        ->assertStatus(422)->assertJsonPath('code', 'match_amount_mismatch');
    ($this->as)()->postJson("/api/v1/bank-statement-lines/{$lines[3]}/match", [
        'journal_line_ids' => [$bankLine($pay5)],
        'remainder' => ['account_id' => LedgerFixtures::account('5600'), 'description' => 'Card processing fee'],
    ])->assertOk()->assertJsonCount(2, 'data.attributes.matches');

    // 10. The correction pair has no ledger counterpart.
    ($this->as)()->postJson("/api/v1/bank-statement-lines/{$lines[4]}/exclude")->assertOk()->assertJsonPath('data.attributes.status', 'excluded');
    ($this->as)()->postJson("/api/v1/bank-statement-lines/{$lines[5]}/exclude")->assertOk();

    // 11. Finalising early is refused while a line is open.
    ($this->as)()->postJson("/api/v1/reconciliations/{$reconciliationId}/finalise")
        ->assertStatus(422)->assertJsonPath('code', 'reconciliation_incomplete');

    // 12. Confirm the rule's proposal.
    ($this->as)()->postJson("/api/v1/bank-statement-lines/{$lines[6]}/create-entry", [
        'account_id' => LedgerFixtures::account('5600'),
        'rule_id' => $ruleId,
    ])->assertOk()->assertJsonPath('data.attributes.matches.0.description', 'Bank account fee')
        ->assertJsonPath('data.attributes.matches.0.source.type', 'bank_rule');

    // 13. Zero difference; finalise.
    ($this->as)()->getJson("/api/v1/bank-accounts/{$this->bank->id}/reconciliation")
        ->assertJsonPath('data.attributes.summary.difference.amount', 0)
        ->assertJsonPath('data.attributes.summary.cleared.amount', 903_00)
        ->assertJsonPath('data.attributes.summary.statement_difference.amount', 0)
        ->assertJsonPath('data.attributes.summary.unmatched', 0)
        ->assertJsonPath('data.attributes.summary.ledger_balance.amount', 903_00);

    ($this->as)()->postJson("/api/v1/reconciliations/{$reconciliationId}/finalise")
        ->assertOk()
        ->assertJsonPath('data.attributes.status', 'finalised')
        ->assertJsonPath('data.attributes.difference.amount', 0)
        ->assertJsonPath('data.attributes.matched', 5)
        ->assertJsonPath('data.attributes.excluded', 2);

    expect($this->bank->fresh()?->last_reconciled_on?->format('Y-m-d'))->toBe('2026-07-31');

    // The workspace is empty and the next reconciliation opens at 903.00.
    ($this->as)()->getJson("/api/v1/bank-accounts/{$this->bank->id}/reconciliation")
        ->assertJsonPath('data.attributes.lines', [])
        ->assertJsonPath('data.attributes.summary.opening.amount', 903_00);

    // 14. The journal and the balance cache agree; the trial balance nets to zero.
    expect(Artisan::call('ledger:balances'))->toBe(0);
    ($this->as)()->getJson('/api/v1/reports/trial-balance?to=2026-07-31')
        ->assertJsonPath('data.attributes.total_net.amount', 0);

    // 15. Importing the same file again adds nothing.
    ($this->as)()->post("/api/v1/bank-accounts/{$this->bank->id}/statements", ['file' => $file(), 'mapping' => BankingFixtures::MAPPING], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.attributes.line_count', 0)
        ->assertJsonPath('data.attributes.skipped_count', 7);

    // 16. A cleared payment cannot be reversed out from under the statement.
    ($this->as)()->postJson("/api/v1/payments/{$pay1->id}/reverse")
        ->assertStatus(422)->assertJsonPath('code', 'entry_reconciled');
});
