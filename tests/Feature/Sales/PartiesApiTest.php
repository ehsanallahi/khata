<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\User;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->as = fn () => $this->actingAsMember($this->owner, $this->tenant);
});

it('creates, updates, archives and deletes a customer', function (): void {
    $id = ($this->as)()->postJson('/api/v1/customers', [
        'name' => 'Acme Ltd',
        'email' => 'ap@acme.test',
        'currency' => 'USD',
        'billing_address' => ['line1' => '1 Main St', 'city' => 'Lahore'],
    ])->assertCreated()
        ->assertJsonPath('data.attributes.payment_terms_days', 30)
        ->assertJsonPath('data.attributes.outstanding.amount', 0)
        ->json('data.id');

    ($this->as)()->patchJson("/api/v1/customers/{$id}", ['payment_terms_days' => 14, 'is_archived' => true])
        ->assertOk()
        ->assertJsonPath('data.attributes.payment_terms_days', 14)
        ->assertJsonPath('data.attributes.is_archived', true);

    ($this->as)()->deleteJson("/api/v1/customers/{$id}")->assertNoContent();
});

it('shows what a customer owes and the credit they hold', function (): void {
    $customer = SalesFixtures::customer();
    $first = SalesFixtures::issuedInvoice($customer, [[300_00]]);
    SalesFixtures::issuedInvoice($customer, [[200_00]]);
    SalesFixtures::received($customer, 400_00, [['document_id' => $first->id, 'amount' => 300_00]]);

    ($this->as)()->getJson("/api/v1/customers/{$customer->id}")
        ->assertJsonPath('data.attributes.outstanding.amount', 200_00)
        ->assertJsonPath('data.attributes.credit.amount', 100_00);

    ($this->as)()->getJson('/api/v1/customers')
        ->assertJsonPath('data.0.attributes.outstanding.amount', 200_00);
});

it('refuses to delete a customer with documents, or change its currency', function (): void {
    $customer = SalesFixtures::customer();
    SalesFixtures::issuedInvoice($customer);

    ($this->as)()->deleteJson("/api/v1/customers/{$customer->id}")
        ->assertUnprocessable()->assertJsonPath('code', 'party_in_use');
    ($this->as)()->patchJson("/api/v1/customers/{$customer->id}", ['currency' => 'EUR'])
        ->assertUnprocessable()->assertJsonPath('code', 'party_in_use');
});

it('refuses new documents for an archived customer', function (): void {
    $customer = SalesFixtures::customer();
    ($this->as)()->patchJson("/api/v1/customers/{$customer->id}", ['is_archived' => true]);

    ($this->as)()->postJson('/api/v1/invoices', SalesFixtures::invoicePayload($customer))
        ->assertUnprocessable()->assertJsonPath('code', 'party_archived');
});

it('limits the receivable account to postable assets', function (): void {
    ($this->as)()->postJson('/api/v1/customers', [
        'name' => 'X', 'currency' => 'USD', 'receivable_account_id' => LedgerFixtures::account('4100'),
    ])->assertUnprocessable()->assertJsonValidationErrors('receivable_account_id');
});

it('manages vendors, tax rates and bank accounts', function (): void {
    ($this->as)()->postJson('/api/v1/vendors', ['name' => 'Paper Co', 'currency' => 'USD'])->assertCreated();

    $rate = ($this->as)()->postJson('/api/v1/tax-rates', ['name' => 'GST', 'rate' => '17'])->assertCreated()->json('data.id');
    ($this->as)()->patchJson("/api/v1/tax-rates/{$rate}", ['rate' => '18.5'])->assertOk()->assertJsonPath('data.attributes.rate', '18.5000');
    ($this->as)()->postJson('/api/v1/tax-rates', ['name' => 'Bad', 'rate' => '101'])->assertUnprocessable();

    ($this->as)()->getJson('/api/v1/bank-accounts')->assertOk()->assertJsonCount(2, 'data');

    // A bank account must sit on an asset account.
    ($this->as)()->postJson('/api/v1/bank-accounts', ['name' => 'Wrong', 'account_id' => LedgerFixtures::account('5200'), 'currency' => 'USD'])
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_bank_account');
});

it('records exchange rates but never overwrites one', function (): void {
    ($this->as)()->postJson('/api/v1/exchange-rates', ['currency' => 'EUR', 'rate' => '1.08', 'rate_date' => '2026-07-01'])->assertCreated();
    ($this->as)()->postJson('/api/v1/exchange-rates', ['currency' => 'EUR', 'rate' => '1.09', 'rate_date' => '2026-07-01'])
        ->assertUnprocessable()->assertJsonValidationErrors('rate_date');
    ($this->as)()->postJson('/api/v1/exchange-rates', ['currency' => 'USD', 'rate' => '1', 'rate_date' => '2026-07-02'])
        ->assertUnprocessable()->assertJsonValidationErrors('currency');

    ($this->as)()->getJson('/api/v1/exchange-rates')->assertJsonCount(1, 'data');
});

it('lets viewers read parties but not change them', function (): void {
    $viewer = LedgerFixtures::member($this->tenant, TenantRole::Viewer);
    $customer = SalesFixtures::customer();

    $this->actingAsMember($viewer, $this->tenant)->getJson('/api/v1/customers')->assertOk();
    $this->actingAsMember($viewer, $this->tenant)->patchJson("/api/v1/customers/{$customer->id}", ['name' => 'x'])->assertForbidden();
});
