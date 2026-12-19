<?php

declare(strict_types=1);

use App\Models\Allocation;
use App\Models\ExchangeRate;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

/*
| The database backstops for documents (migration 2026_12_21_000200): the
| rules hold even against raw SQL, as the ledger's do for journal entries.
*/

beforeEach(function (): void {
    $this->tenant = LedgerFixtures::tenant();
    LedgerFixtures::actAs($this->tenant);
    $this->customer = SalesFixtures::customer();
});

it('refuses to change a posted invoice\'s total', function (): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer);

    DB::table('invoices')->where('id', $invoice->id)->update(['notes' => 'edited', 'total_minor' => 1, 'subtotal_minor' => 1]);
})->throws(QueryException::class, 'document_not_draft')->group('invariants');

it('refuses to delete a posted invoice or to put it back to draft', function (string $sql): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer);

    DB::statement(str_replace(':id', (string) $invoice->id, $sql));
})->with([
    'delete' => ['delete from invoices where id = :id'],
    'back to draft' => ["update invoices set status = 'draft' where id = :id"],
])->throws(QueryException::class, 'document_not_draft')->group('invariants');

it('refuses to add, change or remove lines of a posted invoice', function (string $sql): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer);
    $line = DB::table('invoice_lines')->where('invoice_id', $invoice->id)->first();

    DB::statement(strtr($sql, [':id' => (string) $invoice->id, ':line' => (string) $line->id, ':tenant' => (string) $this->tenant->id, ':account' => (string) $line->account_id]));
})->with([
    'update' => ['update invoice_lines set unit_price_minor = 1 where id = :line'],
    'delete' => ['delete from invoice_lines where id = :line'],
    'insert' => ["insert into invoice_lines (tenant_id, invoice_id, line_number, description, quantity, unit_price_minor, line_total_minor, account_id)
                 values (:tenant, :id, 9, 'sneaky', 1, 1, 1, :account)"],
])->throws(QueryException::class, 'document_not_draft')->group('invariants');

it('lets a posted invoice be voided and sent, which are the only changes allowed', function (): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer);

    DB::table('invoices')->where('id', $invoice->id)->update(['sent_at' => now()]);
    expect(DB::table('invoices')->where('id', $invoice->id)->value('sent_at'))->not->toBeNull();
})->group('invariants');

it('refuses over-allocation at commit, even by raw SQL', function (): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    $payment = SalesFixtures::received($this->customer, 500_00);

    DB::table('allocations')->insert([
        'tenant_id' => $this->tenant->id, 'payment_id' => $payment->id, 'invoice_id' => $invoice->id,
        'allocation_date' => '2026-07-20', 'amount_minor' => 100_01,
        'target_base_minor' => 100_01, 'source_base_minor' => 100_01,
    ]);

    // The trigger is deferred; force the check as a commit would.
    DB::statement('set constraints all immediate');
})->throws(QueryException::class, 'over_allocated')->group('invariants');

it('refuses an allocation joining two customers, even by raw SQL', function (): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    $payment = SalesFixtures::received(SalesFixtures::customer(name: 'Someone else'), 100_00);

    DB::table('allocations')->insert([
        'tenant_id' => $this->tenant->id, 'payment_id' => $payment->id, 'invoice_id' => $invoice->id,
        'allocation_date' => '2026-07-20', 'amount_minor' => 10_00,
        'target_base_minor' => 10_00, 'source_base_minor' => 10_00,
    ]);

    DB::statement('set constraints all immediate');
})->throws(QueryException::class, 'allocation_party_mismatch')->group('invariants');

it('keeps allocations append-only', function (): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    SalesFixtures::received($this->customer, 100_00, [['document_id' => $invoice->id, 'amount' => 100_00]]);
    $id = Allocation::query()->value('id');

    DB::table('allocations')->where('id', $id)->delete();
})->throws(QueryException::class, 'allocation_immutable')->group('invariants');

it('never overwrites an exchange rate', function (): void {
    SalesFixtures::rate('EUR', '1.10');

    DB::table('exchange_rates')->where('id', ExchangeRate::query()->value('id'))->update(['rate' => '2']);
})->throws(QueryException::class, 'exchange_rate_immutable')->group('invariants');

it('has no route that edits a posted invoice\'s total (§3 "What this rules out")', function (): void {
    $user = User::factory()->memberOf($this->tenant)->create();
    $invoice = SalesFixtures::issuedInvoice($this->customer);

    $this->actingAsMember($user, $this->tenant)
        ->patchJson("/api/v1/invoices/{$invoice->id}", SalesFixtures::invoicePayload($this->customer, [[1]]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'document_not_draft');

    expect($invoice->fresh()?->total_minor)->toBe(100_00);
})->group('invariants');
