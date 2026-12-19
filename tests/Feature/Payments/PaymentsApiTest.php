<?php

declare(strict_types=1);

use App\Models\Payment;
use App\Models\User;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->customer = SalesFixtures::customer();
    $this->as = fn () => $this->actingAsMember($this->owner, $this->tenant);
});

function paymentBody(int $customerId, int $amount, array $allocations = []): array
{
    return [
        'direction' => 'received',
        'party_id' => $customerId,
        'payment_date' => '2026-07-20',
        'bank_account_id' => SalesFixtures::bank()->id,
        'amount' => $amount,
        'method' => 'bank_transfer',
        'allocations' => $allocations,
    ];
}

it('splits one payment across several invoices', function (): void {
    $a = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    $b = SalesFixtures::issuedInvoice($this->customer, [[200_00]]);

    ($this->as)()->postJson('/api/v1/payments', paymentBody($this->customer->id, 250_00, [
        ['document_id' => $a->id, 'amount' => 100_00],
        ['document_id' => $b->id, 'amount' => 150_00],
    ]))->assertCreated()
        ->assertJsonPath('data.attributes.allocated.amount', 250_00)
        ->assertJsonCount(2, 'data.attributes.allocations');

    ($this->as)()->getJson("/api/v1/invoices/{$a->id}")->assertJsonPath('data.attributes.display_status', 'paid');
    ($this->as)()->getJson("/api/v1/invoices/{$b->id}")->assertJsonPath('data.attributes.open.amount', 50_00);
});

it('refuses to allocate more than is open, more than the payment, or to another customer', function (): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    $other = SalesFixtures::issuedInvoice(SalesFixtures::customer(name: 'Other'), [[100_00]]);

    ($this->as)()->postJson('/api/v1/payments', paymentBody($this->customer->id, 200_00, [['document_id' => $invoice->id, 'amount' => 150_00]]))
        ->assertUnprocessable()->assertJsonPath('code', 'over_allocated');

    ($this->as)()->postJson('/api/v1/payments', paymentBody($this->customer->id, 50_00, [['document_id' => $invoice->id, 'amount' => 60_00]]))
        ->assertUnprocessable()->assertJsonValidationErrors('allocations');

    ($this->as)()->postJson('/api/v1/payments', paymentBody($this->customer->id, 100_00, [['document_id' => $other->id, 'amount' => 100_00]]))
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_allocation');

    // Nothing partial survived any of those.
    expect(Payment::query()->count())->toBe(0);
});

it('applies an unallocated remainder later', function (): void {
    $payment = SalesFixtures::received($this->customer, 100_00);
    $invoice = SalesFixtures::issuedInvoice($this->customer, [[60_00]], '2026-07-21');

    ($this->as)()->postJson("/api/v1/payments/{$payment->id}/allocate", [
        'allocations' => [['document_id' => $invoice->id, 'amount' => 60_00]],
        'date' => '2026-07-22',
    ])->assertOk()->assertJsonPath('data.attributes.unallocated.amount', 40_00);
});

it('reverses a payment, reopening what it settled, and refuses to reverse twice', function (): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    $payment = SalesFixtures::received($this->customer, 100_00, [['document_id' => $invoice->id, 'amount' => 100_00]]);

    ($this->as)()->postJson("/api/v1/payments/{$payment->id}/reverse")
        ->assertOk()
        ->assertJsonPath('data.attributes.status', 'reversed')
        ->assertJsonPath('data.attributes.allocations.0.reversed_at', fn ($v) => $v !== null);

    ($this->as)()->getJson("/api/v1/invoices/{$invoice->id}")->assertJsonPath('data.attributes.display_status', 'issued');

    ($this->as)()->postJson("/api/v1/payments/{$payment->id}/reverse")
        ->assertUnprocessable()->assertJsonPath('code', 'payment_not_posted');
});

it('has no route that edits or deletes a payment', function (): void {
    $payment = SalesFixtures::received($this->customer, 100_00);

    ($this->as)()->patchJson("/api/v1/payments/{$payment->id}", ['amount' => 1])->assertStatus(405);
    ($this->as)()->deleteJson("/api/v1/payments/{$payment->id}")->assertStatus(405);
});

it('records a double-submitted payment once (Idempotency-Key, §7)', function (): void {
    $invoice = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    $body = paymentBody($this->customer->id, 100_00, [['document_id' => $invoice->id, 'amount' => 100_00]]);
    $headers = ['Idempotency-Key' => 'pay-once-123'];

    $first = ($this->as)()->postJson('/api/v1/payments', $body, $headers)->assertCreated();
    $second = ($this->as)()->postJson('/api/v1/payments', $body, $headers)
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(Payment::query()->count())->toBe(1);
});

it('needs the bank amount for a payment into a bank account in another currency (FR-5.3)', function (): void {
    $eur = SalesFixtures::customer('EUR', 'Euro GmbH');

    ($this->as)()->postJson('/api/v1/payments', [...paymentBody($eur->id, 100_00), 'fx_rate' => '1.1'])
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_bank_amount');

    ($this->as)()->postJson('/api/v1/payments', [...paymentBody($eur->id, 100_00), 'fx_rate' => '1.1', 'bank_amount' => 109_00])
        ->assertCreated()
        ->assertJsonPath('data.attributes.amount.currency', 'EUR')
        ->assertJsonPath('data.attributes.bank_amount.amount', 109_00)
        ->assertJsonPath('data.attributes.bank_amount.currency', 'USD')
        ->assertJsonPath('data.attributes.base_amount.amount', 110_00);
});

it('refuses a bank amount that differs from a same-currency payment', function (): void {
    ($this->as)()->postJson('/api/v1/payments', [...paymentBody($this->customer->id, 100_00), 'bank_amount' => 99_00])
        ->assertUnprocessable()->assertJsonPath('code', 'invalid_bank_amount');
});

it('filters payments by party only together with a direction, since customer and vendor ids overlap', function (): void {
    $vendor = SalesFixtures::vendor();
    SalesFixtures::received($this->customer, 100_00);
    SalesFixtures::made($vendor, 40_00);

    ($this->as)()->getJson("/api/v1/payments?party_id={$vendor->id}")
        ->assertUnprocessable()->assertJsonValidationErrors('direction');
    ($this->as)()->getJson("/api/v1/payments?party_id={$vendor->id}&direction=made")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.attributes.amount.amount', 40_00);
    // The customer's id names no vendor payment, whatever vendor shares it.
    ($this->as)()->getJson("/api/v1/payments?party_id={$this->customer->id}&direction=received")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.attributes.amount.amount', 100_00);
});

it('lists the open documents a payment or credit can still be applied to', function (): void {
    $unpaid = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    $partial = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    $paid = SalesFixtures::issuedInvoice($this->customer, [[100_00]]);
    SalesFixtures::received($this->customer, 150_00, [
        ['document_id' => $partial->id, 'amount' => 50_00],
        ['document_id' => $paid->id, 'amount' => 100_00],
    ]);

    $ids = ($this->as)()->getJson("/api/v1/invoices?status=open&party_id={$this->customer->id}&sort=date")
        ->assertOk()->json('data.*.id');

    expect($ids)->toBe([(string) $unpaid->id, (string) $partial->id]);
    ($this->as)()->getJson('/api/v1/credit-notes?status=overdue')->assertOk()->assertJsonCount(0, 'data');
});
