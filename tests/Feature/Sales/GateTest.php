<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Support\Ledger\LedgerFixtures;

/*
| SRS §10 phase 4 gate: "an invoice issued, part-paid and credited still
| balances". Driven through the HTTP API the way the SPA does it, checking
| after every step that the trial balance nets to zero and that the
| receivable account equals what is still open on the invoice.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->as = fn () => $this->actingAsMember($this->owner, $this->tenant);
});

/**
 * @return array{nets: bool, receivable: int}
 */
function ledgerState(Closure $as): array
{
    $tb = $as()->getJson('/api/v1/reports/trial-balance?to=2026-12-31')->assertOk()->json();
    $receivable = 0;

    foreach ($tb['data']['attributes']['rows'] ?? [] as $row) {
        if ($row['account']['code'] === '1200') {
            $receivable = $row['debit']['amount'] - $row['credit']['amount'];
        }
    }

    $totals = $tb['data']['attributes'];

    return [
        'nets' => $totals['total_debit']['amount'] === $totals['total_credit']['amount'],
        'receivable' => $receivable,
    ];
}

it('keeps an invoice that is issued, part-paid and credited in balance (phase 4 gate)', function (): void {
    $as = $this->as;

    $customer = $as()->postJson('/api/v1/customers', ['name' => 'Acme Ltd', 'email' => 'ap@acme.test', 'currency' => 'USD'])
        ->assertCreated()->json('data.id');
    $vat = $as()->postJson('/api/v1/tax-rates', ['name' => 'VAT', 'rate' => '17.5'])->assertCreated()->json('data.id');
    $bank = $as()->getJson('/api/v1/bank-accounts')->assertOk()->json('data.1.id');
    $sales = LedgerFixtures::account('4100');

    // 1. Draft and issue: 4 × 250.00 with VAT, less a 50.00 discount.
    //    Net 950.00, VAT 166.25, total 1,116.25.
    $invoice = $as()->postJson('/api/v1/invoices', [
        'customer_id' => $customer,
        'issue_date' => '2026-07-01',
        'discount' => 50_00,
        'lines' => [['description' => 'Licence', 'quantity' => 4, 'unit_price' => 250_00, 'account_id' => $sales, 'tax_rate_id' => $vat]],
    ])->assertCreated()->assertJsonPath('data.attributes.status', 'draft')->json('data.id');

    $as()->postJson("/api/v1/invoices/{$invoice}/issue")
        ->assertOk()
        ->assertJsonPath('data.attributes.number', 'INV-00001')
        ->assertJsonPath('data.attributes.total.amount', 1_116_25)
        ->assertJsonPath('data.attributes.display_status', 'issued');

    expect(ledgerState($as))->toBe(['nets' => true, 'receivable' => 1_116_25]);

    // 2. Part payment of 500.00.
    $as()->postJson('/api/v1/payments', [
        'direction' => 'received',
        'party_id' => $customer,
        'payment_date' => '2026-07-10',
        'bank_account_id' => $bank,
        'amount' => 500_00,
        'method' => 'bank_transfer',
        'allocations' => [['document_id' => $invoice, 'amount' => 500_00]],
    ])->assertCreated()->assertJsonPath('data.attributes.unallocated.amount', 0);

    $as()->getJson("/api/v1/invoices/{$invoice}")
        ->assertJsonPath('data.attributes.display_status', 'partial')
        ->assertJsonPath('data.attributes.open.amount', 616_25);

    expect(ledgerState($as))->toBe(['nets' => true, 'receivable' => 616_25]);

    // 3. Credit one licence: 250.00 + 43.75 VAT = 293.75, applied to the invoice.
    $credit = $as()->postJson('/api/v1/credit-notes', [
        'customer_id' => $customer,
        'invoice_id' => $invoice,
        'issue_date' => '2026-07-15',
        'lines' => [['description' => 'Licence returned', 'quantity' => 1, 'unit_price' => 250_00, 'account_id' => $sales, 'tax_rate_id' => $vat]],
    ])->assertCreated()->json('data.id');

    $as()->postJson("/api/v1/credit-notes/{$credit}/issue")
        ->assertOk()
        ->assertJsonPath('data.attributes.number', 'CN-00001')
        ->assertJsonPath('data.attributes.total.amount', 293_75)
        ->assertJsonPath('data.attributes.unallocated.amount', 0);

    $as()->getJson("/api/v1/invoices/{$invoice}")
        ->assertJsonPath('data.attributes.display_status', 'partial')
        ->assertJsonPath('data.attributes.open.amount', 322_50)
        ->assertJsonCount(2, 'data.attributes.allocations');

    expect(ledgerState($as))->toBe(['nets' => true, 'receivable' => 322_50]);

    // 4. The rest is paid: the invoice is paid and the receivable is clear.
    $as()->postJson('/api/v1/payments', [
        'direction' => 'received',
        'party_id' => $customer,
        'payment_date' => '2026-07-20',
        'bank_account_id' => $bank,
        'amount' => 322_50,
        'method' => 'card',
        'allocations' => [['document_id' => $invoice, 'amount' => 322_50]],
    ])->assertCreated();

    $as()->getJson("/api/v1/invoices/{$invoice}")
        ->assertJsonPath('data.attributes.display_status', 'paid')
        ->assertJsonPath('data.attributes.open.amount', 0);

    $as()->getJson("/api/v1/customers/{$customer}")
        ->assertJsonPath('data.attributes.outstanding.amount', 0)
        ->assertJsonPath('data.attributes.credit.amount', 0);

    expect(ledgerState($as))->toBe(['nets' => true, 'receivable' => 0]);

    // The balance cache agrees with the journal after all of it.
    $this->artisan('ledger:balances')->assertSuccessful();
});
