<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Jobs\SendInvoiceEmail;
use App\Mail\InvoiceMail;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->customer = SalesFixtures::customer();
    $this->as = fn () => $this->actingAsMember($this->owner, $this->tenant);
});

function invoiceBody(int $customerId, array $overrides = []): array
{
    return array_replace([
        'customer_id' => $customerId,
        'issue_date' => '2026-07-01',
        'lines' => [['description' => 'Work', 'quantity' => '1.5', 'unit_price' => 100_00, 'account_id' => LedgerFixtures::account('4100')]],
    ], $overrides);
}

it('creates a draft with totals worked out on the server and the customer\'s terms', function (): void {
    ($this->as)()->postJson('/api/v1/invoices', invoiceBody($this->customer->id))
        ->assertCreated()
        ->assertJsonPath('data.type', 'invoices')
        ->assertJsonPath('data.attributes.status', 'draft')
        ->assertJsonPath('data.attributes.number', null)
        ->assertJsonPath('data.attributes.due_date', '2026-07-31')
        ->assertJsonPath('data.attributes.total.amount', 150_00)
        ->assertJsonPath('data.attributes.total.formatted', '$150.00')
        ->assertJsonPath('data.attributes.lines.0.quantity', '1.5000')
        ->assertJsonPath('data.attributes.lines.0.account.code', '4100');
});

it('validates the payload', function (array $overrides, string $field): void {
    ($this->as)()->postJson('/api/v1/invoices', invoiceBody($this->customer->id, $overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'no lines' => [['lines' => []], 'lines'],
    'zero quantity' => [['lines' => [['description' => 'x', 'quantity' => 0, 'unit_price' => 1, 'account_id' => 1]]], 'lines.0.quantity'],
    'five decimal quantity' => [['lines' => [['description' => 'x', 'quantity' => '1.00001', 'unit_price' => 1, 'account_id' => 1]]], 'lines.0.quantity'],
    'float price' => [['lines' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 10.5, 'account_id' => 1]]], 'lines.0.unit_price'],
    'due before issue' => [['due_date' => '2026-06-01'], 'due_date'],
    'negative discount' => [['discount' => -1], 'discount'],
]);

it('rejects a discount larger than the subtotal with a domain code', function (): void {
    ($this->as)()->postJson('/api/v1/invoices', invoiceBody($this->customer->id, ['discount' => 150_01]))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_discount');
});

it('needs an exchange rate for a foreign-currency customer, and uses the recorded one', function (): void {
    $eur = SalesFixtures::customer('EUR', 'Euro GmbH');

    ($this->as)()->postJson('/api/v1/invoices', invoiceBody($eur->id))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'exchange_rate_missing');

    ($this->as)()->postJson('/api/v1/exchange-rates', ['currency' => 'EUR', 'rate' => '1.0850', 'rate_date' => '2026-06-30'])->assertCreated();

    ($this->as)()->postJson('/api/v1/invoices', invoiceBody($eur->id))
        ->assertCreated()
        ->assertJsonPath('data.attributes.currency', 'EUR')
        ->assertJsonPath('data.attributes.fx_rate', '1.08500000');
});

it('replaces a draft, deletes a draft, and refuses both once issued', function (): void {
    $id = ($this->as)()->postJson('/api/v1/invoices', invoiceBody($this->customer->id))->json('data.id');

    ($this->as)()->patchJson("/api/v1/invoices/{$id}", invoiceBody($this->customer->id, ['notes' => 'Thanks']))
        ->assertOk()
        ->assertJsonPath('data.attributes.notes', 'Thanks');

    ($this->as)()->postJson("/api/v1/invoices/{$id}/issue")->assertOk();

    ($this->as)()->patchJson("/api/v1/invoices/{$id}", invoiceBody($this->customer->id))
        ->assertUnprocessable()->assertJsonPath('code', 'document_not_draft');
    ($this->as)()->deleteJson("/api/v1/invoices/{$id}")
        ->assertUnprocessable()->assertJsonPath('code', 'document_not_draft');

    $draft = ($this->as)()->postJson('/api/v1/invoices', invoiceBody($this->customer->id))->json('data.id');
    ($this->as)()->deleteJson("/api/v1/invoices/{$draft}")->assertNoContent();
    ($this->as)()->getJson("/api/v1/invoices/{$draft}")->assertNotFound();
});

it('voids an unpaid invoice but not one with a payment applied', function (): void {
    $unpaid = SalesFixtures::issuedInvoice($this->customer);
    ($this->as)()->postJson("/api/v1/invoices/{$unpaid->id}/void")
        ->assertOk()
        ->assertJsonPath('data.attributes.status', 'void')
        ->assertJsonPath('data.attributes.display_status', 'void');

    $paid = SalesFixtures::issuedInvoice($this->customer);
    SalesFixtures::received($this->customer, 10_00, [['document_id' => $paid->id, 'amount' => 10_00]]);
    ($this->as)()->postJson("/api/v1/invoices/{$paid->id}/void")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'document_has_allocations');
});

it('filters by derived payment status', function (): void {
    $unpaid = SalesFixtures::issuedInvoice($this->customer);
    $partial = SalesFixtures::issuedInvoice($this->customer);
    $paid = SalesFixtures::issuedInvoice($this->customer);
    SalesFixtures::received($this->customer, 150_00, [
        ['document_id' => $partial->id, 'amount' => 50_00],
        ['document_id' => $paid->id, 'amount' => 100_00],
    ]);

    $ids = fn (string $status): array => array_map('intval', array_column(
        ($this->as)()->getJson("/api/v1/invoices?status={$status}")->assertOk()->json('data'), 'id',
    ));

    expect($ids('unpaid'))->toBe([$unpaid->id])
        ->and($ids('partial'))->toBe([$partial->id])
        ->and($ids('paid'))->toBe([$paid->id])
        ->and($ids('overdue'))->toBe([]);

    $this->travelTo('2026-09-01');
    expect($ids('overdue'))->toEqualCanonicalizing([$unpaid->id, $partial->id]);
});

it('lists without N+1 queries (strict mode would throw)', function (): void {
    foreach (range(1, 3) as $i) {
        SalesFixtures::issuedInvoice($this->customer);
    }

    ($this->as)()->getJson('/api/v1/invoices?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 3);
});

it('lets a viewer read but not write', function (): void {
    $viewer = LedgerFixtures::member($this->tenant, TenantRole::Viewer);
    $invoice = SalesFixtures::issuedInvoice($this->customer);

    $this->actingAsMember($viewer, $this->tenant)->getJson("/api/v1/invoices/{$invoice->id}")->assertOk();
    $this->actingAsMember($viewer, $this->tenant)->postJson('/api/v1/invoices', invoiceBody($this->customer->id))->assertForbidden();
    $this->actingAsMember($viewer, $this->tenant)->postJson("/api/v1/invoices/{$invoice->id}/void")->assertForbidden();
});

it('audits create, issue and void', function (): void {
    $id = ($this->as)()->postJson('/api/v1/invoices', invoiceBody($this->customer->id))->json('data.id');
    ($this->as)()->postJson("/api/v1/invoices/{$id}/issue");
    ($this->as)()->postJson("/api/v1/invoices/{$id}/void");

    expect(AuditLog::query()->where('auditable_type', 'invoices')->where('auditable_id', $id)->orderBy('id')->pluck('event')->map->value->all())
        ->toBe(['created', 'issued', 'voided']);
});

it('renders a PDF and serves it only through a signed link', function (): void {
    Storage::fake('local');
    $invoice = SalesFixtures::issuedInvoice($this->customer);

    $url = ($this->as)()->getJson("/api/v1/invoices/{$invoice->id}/pdf")
        ->assertOk()
        ->assertJsonPath('meta.status', 'ready')
        ->json('meta.url');

    ($this->as)()->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    // Without the signature the same path is refused.
    ($this->as)()->get(strtok($url, '?'))->assertForbidden();

    expect(Storage::disk('local')->allFiles("invoices/{$this->tenant->id}"))->toHaveCount(1);
});

it('answers 202 while the PDF job is still queued', function (): void {
    Storage::fake('local');
    Queue::fake();
    $invoice = SalesFixtures::issuedInvoice($this->customer);

    ($this->as)()->getJson("/api/v1/invoices/{$invoice->id}/pdf")
        ->assertStatus(202)
        ->assertJsonPath('meta.status', 'rendering');
});

it('queues the email, marks the invoice sent, and attaches the PDF', function (): void {
    Storage::fake('local');
    Mail::fake();
    $invoice = SalesFixtures::issuedInvoice($this->customer);

    ($this->as)()->postJson("/api/v1/invoices/{$invoice->id}/send")
        ->assertOk()
        ->assertJsonPath('data.attributes.display_status', 'sent');

    Mail::assertSent(InvoiceMail::class, fn (InvoiceMail $mail): bool => $mail->hasTo('billing@acme.test')
        && count($mail->attachments()) === 1);
});

it('dispatches the send job only after commit and refuses drafts and customers without email', function (): void {
    Queue::fake();
    $draft = ($this->as)()->postJson('/api/v1/invoices', invoiceBody($this->customer->id))->json('data.id');

    ($this->as)()->postJson("/api/v1/invoices/{$draft}/send")
        ->assertUnprocessable()->assertJsonPath('code', 'document_not_posted');

    $noEmail = SalesFixtures::customer(name: 'Walk-in', email: null);
    $invoice = SalesFixtures::issuedInvoice($noEmail);
    ($this->as)()->postJson("/api/v1/invoices/{$invoice->id}/send")
        ->assertUnprocessable()->assertJsonPath('code', 'customer_email_missing');

    Queue::assertNotPushed(SendInvoiceEmail::class);
});

it('prints the billing address in address order, whatever order jsonb keeps', function (): void {
    $customer = SalesFixtures::customer();
    $customer->billing_address = ['country' => 'Pakistan', 'city' => 'Lahore', 'line1' => '1 Mall Road', 'postal_code' => '54000'];
    $customer->save();
    $invoice = SalesFixtures::issuedInvoice($customer->fresh() ?? $customer);

    $html = view('pdf.invoice', [
        'invoice' => $invoice->fresh(['customer', 'lines']),
        'tenant' => $this->tenant,
        'money' => fn (int $amount): string => (string) $amount,
    ])->render();

    expect(strpos($html, '1 Mall Road'))->toBeLessThan(strpos($html, 'Lahore'))
        ->and(strpos($html, 'Lahore'))->toBeLessThan(strpos($html, '54000'))
        ->and(strpos($html, '54000'))->toBeLessThan(strpos($html, 'Pakistan'));
});
