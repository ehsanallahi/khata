<?php

declare(strict_types=1);

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->vendor = SalesFixtures::vendor();
    $this->as = fn () => $this->actingAsMember($this->owner, $this->tenant);
});

it('approves a bill: Dr expense and tax recoverable, Cr payable', function (): void {
    $vat = SalesFixtures::taxRate('10');

    $id = ($this->as)()->postJson('/api/v1/bills', [
        'vendor_id' => $this->vendor->id,
        'bill_date' => '2026-07-01',
        'vendor_reference' => 'SUP-881',
        'lines' => [['description' => 'Paper', 'quantity' => 2, 'unit_price' => 50_00, 'account_id' => LedgerFixtures::account('5500'), 'tax_rate_id' => $vat->id]],
    ])->assertCreated()
        ->assertJsonPath('data.attributes.due_date', '2026-07-15')
        ->json('data.id');

    $entryId = ($this->as)()->postJson("/api/v1/bills/{$id}/approve")
        ->assertOk()
        ->assertJsonPath('data.attributes.number', 'BILL-00001')
        ->assertJsonPath('data.attributes.total.amount', 110_00)
        ->assertJsonPath('data.attributes.display_status', 'approved')
        ->json('data.attributes.journal_entry_id');

    ($this->as)()->getJson("/api/v1/journal-entries/{$entryId}")
        ->assertJsonPath('data.attributes.source.type', 'bill')
        ->assertJsonPath('data.attributes.lines.0.account.code', '2110')
        ->assertJsonPath('data.attributes.lines.0.credit.amount', 110_00)
        ->assertJsonPath('data.attributes.lines.1.account.code', '5500')
        ->assertJsonPath('data.attributes.lines.2.account.code', '1300')
        ->assertJsonPath('data.attributes.lines.2.debit.amount', 10_00);
});

it('pays a bill and shows it paid', function (): void {
    $bill = SalesFixtures::approvedBill($this->vendor, 80_00);

    ($this->as)()->postJson('/api/v1/payments', [
        'direction' => 'made',
        'party_id' => $this->vendor->id,
        'payment_date' => '2026-07-20',
        'bank_account_id' => SalesFixtures::bank()->id,
        'amount' => 80_00,
        'method' => 'bank_transfer',
        'allocations' => [['document_id' => $bill->id, 'amount' => 80_00]],
    ])->assertCreated()->assertJsonPath('data.attributes.number', 'PAY-00001');

    ($this->as)()->getJson("/api/v1/bills/{$bill->id}")
        ->assertJsonPath('data.attributes.display_status', 'paid');
    ($this->as)()->getJson("/api/v1/vendors/{$this->vendor->id}")
        ->assertJsonPath('data.attributes.outstanding.amount', 0);
});

it('records an expense in one step and voids it', function (): void {
    $id = ($this->as)()->postJson('/api/v1/expenses', [
        'bank_account_id' => SalesFixtures::bank()->id,
        'vendor_id' => $this->vendor->id,
        'expense_date' => '2026-07-03',
        'lines' => [['description' => 'Taxi', 'quantity' => 1, 'unit_price' => 25_00, 'account_id' => LedgerFixtures::account('5800')]],
    ])->assertCreated()
        ->assertJsonPath('data.attributes.status', 'posted')
        ->assertJsonPath('data.attributes.number', 'EXP-00001')
        ->json('data.id');

    ($this->as)()->postJson("/api/v1/expenses/{$id}/void")
        ->assertOk()
        ->assertJsonPath('data.attributes.status', 'void');
    ($this->as)()->postJson("/api/v1/expenses/{$id}/void")
        ->assertUnprocessable()->assertJsonPath('code', 'document_not_posted');
});

it('refuses an expense from a bank account in another currency than the vendor', function (): void {
    $eurVendor = SalesFixtures::vendor('EUR', 'Euro Supplies');

    ($this->as)()->postJson('/api/v1/expenses', [
        'bank_account_id' => SalesFixtures::bank()->id,
        'vendor_id' => $eurVendor->id,
        'expense_date' => '2026-07-03',
        'lines' => [['description' => 'Taxi', 'quantity' => 1, 'unit_price' => 25_00, 'account_id' => LedgerFixtures::account('5800')]],
    ])->assertUnprocessable()->assertJsonPath('code', 'party_currency_mismatch');
});

it('attaches a receipt, serves it through a signed link, and deletes it', function (): void {
    Storage::fake('local');
    $bill = SalesFixtures::approvedBill($this->vendor);

    $attachment = ($this->as)()->post("/api/v1/bills/{$bill->id}/attachments", [
        'file' => UploadedFile::fake()->image('receipt.jpg', 200, 300),
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.attributes.is_image', true)
        ->assertJsonPath('data.attributes.original_name', 'receipt.jpg')
        ->json('data.attributes');

    $stored = Attachment::query()->findOrFail($attachment['id']);
    Storage::disk('local')->assertExists($stored->path);
    expect($stored->path)->not->toContain('receipt.jpg');

    ($this->as)()->get($attachment['url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    ($this->as)()->getJson("/api/v1/bills/{$bill->id}")->assertJsonCount(1, 'data.attributes.attachments');

    ($this->as)()->deleteJson("/api/v1/attachments/{$stored->id}")->assertNoContent();
    Storage::disk('local')->assertMissing($stored->path);
});

it('accepts only images and PDFs by content', function (): void {
    Storage::fake('local');
    $bill = SalesFixtures::approvedBill($this->vendor);

    // A real file, not UploadedFile::fake(): fakes report the MIME type of
    // their extension, and the point here is that content decides.
    $path = tempnam(sys_get_temp_dir(), 'att');
    file_put_contents($path, '<?php echo "not a pdf";');

    ($this->as)()->post("/api/v1/bills/{$bill->id}/attachments", [
        'file' => new UploadedFile($path, 'receipt.pdf', 'application/pdf', null, true),
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
});
