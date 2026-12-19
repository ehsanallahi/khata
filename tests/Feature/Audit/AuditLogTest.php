<?php

declare(strict_types=1);

use App\Audit\Auditable;
use App\Enums\TenantRole;
use App\Http\Requests\Audit\ListAuditLogsRequest;
use App\Models\AuditLog;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

/*
| FR-8.5 and §6 Auditability: every create, update, post, reverse, close and
| lock writes an audit row with actor and before/after state, and the log is
| append-only — in the database, not just by convention.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
});

/**
 * @return list<string>
 */
function auditEvents(string $type, int $id): array
{
    return AuditLog::query()->where('auditable_type', $type)->where('auditable_id', $id)
        ->orderBy('id')->get()->map(fn (AuditLog $log): string => $log->event->value)->all();
}

it('logs a journal entry from draft to reversal, with the actor', function (): void {
    $as = fn () => $this->actingAsMember($this->owner, $this->tenant);

    $id = (int) $as()->postJson('/api/v1/journal-entries', LedgerFixtures::payload(1_000))->json('data.id');
    $as()->patchJson("/api/v1/journal-entries/{$id}", [...LedgerFixtures::payload(2_000), 'description' => 'Corrected'])->assertOk();
    $as()->postJson("/api/v1/journal-entries/{$id}/post")->assertOk();
    $reversalId = $as()->postJson("/api/v1/journal-entries/{$id}/reverse")->json('data.id');

    expect(auditEvents('journal-entries', $id))->toBe(['created', 'updated', 'posted', 'reversed'])
        ->and(auditEvents('journal-entries', (int) $reversalId))->toBe(['posted']);

    $update = AuditLog::query()->where('auditable_id', $id)->where('event', 'updated')->sole();
    expect($update->before)->toMatchArray(['description' => 'Office rent July', 'status' => 'draft'])
        ->and($update->before['lines'][0]['debit'])->toBe(1_000)
        ->and($update->after)->toMatchArray(['description' => 'Corrected'])
        ->and($update->after['lines'][0]['debit'])->toBe(2_000)
        ->and($update->user_id)->toBe($this->owner->id);

    $posted = AuditLog::query()->where('auditable_id', $id)->where('event', 'posted')->sole();
    expect($posted->before['status'])->toBe('draft')
        ->and($posted->after['status'])->toBe('posted')
        ->and($posted->after['entry_number'])->toBe(1);

    expect(AuditLog::query()->where('auditable_id', $id)->where('event', 'reversed')->sole()->after)
        ->toBe(['reversed_by_entry_id' => (int) $reversalId]);
});

it('logs a deleted draft with its last state', function (): void {
    $as = fn () => $this->actingAsMember($this->owner, $this->tenant);
    $id = $as()->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->json('data.id');

    $as()->deleteJson("/api/v1/journal-entries/{$id}")->assertNoContent();

    $deleted = AuditLog::query()->where('auditable_id', $id)->where('event', 'deleted')->sole();
    expect($deleted->before['description'])->toBe('Office rent July')
        ->and($deleted->after)->toBeNull();
});

it('logs entries posted directly by modules, not only drafts', function (): void {
    $entry = LedgerFixtures::post();

    expect(auditEvents('journal-entries', $entry->id))->toBe(['posted']);
});

it('logs the chart and fiscal year a new tenant starts with', function (): void {
    expect(AuditLog::query()->where('auditable_type', 'accounts')->where('event', 'created')->count())->toBe(38)
        ->and(AuditLog::query()->where('auditable_type', 'fiscal-years')->where('event', 'created')->count())->toBe(1);
});

it('refuses to change or remove a row, even through raw SQL', function (string $sql): void {
    LedgerFixtures::post();

    // A savepoint, so the refusal does not abort the test's transaction.
    expect(fn () => DB::transaction(fn () => DB::statement($sql)))
        ->toThrow(QueryException::class, 'audit_log_append_only');

    expect(AuditLog::query()->count())->toBeGreaterThan(0);
})->with([
    'update' => ["update audit_logs set event = 'tampered'"],
    'delete' => ['delete from audit_logs'],
    'truncate' => ['truncate audit_logs'],
]);

it('lists an entry\'s history newest first, for any member', function (): void {
    $viewer = LedgerFixtures::member($this->tenant, TenantRole::Viewer);
    $id = $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->json('data.id');
    $this->actingAsMember($this->owner, $this->tenant)->postJson("/api/v1/journal-entries/{$id}/post")->assertOk();

    $this->actingAsMember($viewer, $this->tenant)->getJson("/api/v1/audit-logs?auditable_type=journal-entries&auditable_id={$id}")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.type', 'audit-logs')
        ->assertJsonPath('data.0.attributes.event', 'posted')
        ->assertJsonPath('data.0.attributes.user.name', $this->owner->name)
        ->assertJsonPath('data.1.attributes.event', 'created');
});

it('requires an id with a type filter', function (): void {
    $this->actingAsMember($this->owner, $this->tenant)->getJson('/api/v1/audit-logs?auditable_type=accounts')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['auditable_id']);
});

it('never shows another tenant\'s history', function (): void {
    $other = LedgerFixtures::tenant();
    $theirs = LedgerFixtures::postIn($other);

    $this->actingAsMember($this->owner, $this->tenant)->getJson("/api/v1/audit-logs?auditable_type=journal-entries&auditable_id={$theirs->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data');

    expect(JournalEntry::query()->count())->toBe(0);
});

it('serves the history of every auditable record type, invoices included', function (): void {
    $invoice = SalesFixtures::issuedInvoice(SalesFixtures::customer());

    $this->actingAsMember($this->owner, $this->tenant)->getJson("/api/v1/audit-logs?auditable_type=invoices&auditable_id={$invoice->id}")
        ->assertOk()
        ->assertJsonPath('data.0.attributes.event', 'issued')
        ->assertJsonPath('data.0.attributes.auditable_type', 'invoices');

    // The list of filterable types is every type a model reports.
    $models = glob(app_path('Models/*.php')) ?: [];
    $reported = [];
    foreach ($models as $file) {
        $class = 'App\\Models\\'.basename($file, '.php');
        if (is_subclass_of($class, Auditable::class)) {
            $reported[] = (new $class)->auditType();
        }
    }
    sort($reported);
    $accepted = ListAuditLogsRequest::TYPES;
    sort($accepted);

    expect($accepted)->toBe($reported);
});
