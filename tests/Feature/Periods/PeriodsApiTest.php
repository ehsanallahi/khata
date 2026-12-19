<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\AuditLog;
use App\Models\User;
use Tests\Support\Ledger\LedgerFixtures;

/*
| FR-8.1 period close over HTTP, with the FR-8.4 role split: owners and
| accountants close; only owners reopen and lock; locking is permanent.
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
    $this->accountant = LedgerFixtures::member($this->tenant, TenantRole::Accountant);
    $this->july = LedgerFixtures::period('2026-07-15')->id;
});

it('lists the periods in date order with their fiscal year', function (): void {
    $this->actingAsMember($this->owner, $this->tenant)->getJson('/api/v1/periods')
        ->assertOk()
        ->assertJsonPath('meta.total', 12)
        ->assertJsonPath('data.0.type', 'periods')
        ->assertJsonPath('data.0.attributes.starts_on', '2026-01-01')
        ->assertJsonPath('data.0.attributes.ends_on', '2026-01-31')
        ->assertJsonPath('data.0.attributes.status', 'open')
        ->assertJsonPath('data.0.attributes.fiscal_year.starts_on', '2026-01-01')
        ->assertJsonPath('data.11.attributes.starts_on', '2026-12-01');
});

it('lets an accountant close a period, which then refuses postings', function (): void {
    $this->actingAsMember($this->accountant, $this->tenant)->postJson("/api/v1/periods/{$this->july}/close")
        ->assertOk()
        ->assertJsonPath('data.attributes.status', 'closed');

    $id = $this->actingAsMember($this->accountant, $this->tenant)
        ->postJson('/api/v1/journal-entries', LedgerFixtures::payload())
        ->json('data.id');

    $this->actingAsMember($this->accountant, $this->tenant)->postJson("/api/v1/journal-entries/{$id}/post")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'period_not_open');
});

it('keeps reopening and locking for owners', function (string $action): void {
    $this->actingAsMember($this->owner, $this->tenant)->postJson("/api/v1/periods/{$this->july}/close")->assertOk();

    $this->actingAsMember($this->accountant, $this->tenant)->postJson("/api/v1/periods/{$this->july}/{$action}")
        ->assertForbidden();
})->with(['reopen', 'lock']);

it('does not let a viewer close a period', function (): void {
    $viewer = LedgerFixtures::member($this->tenant, TenantRole::Viewer);

    $this->actingAsMember($viewer, $this->tenant)->getJson('/api/v1/periods')->assertOk();
    $this->actingAsMember($viewer, $this->tenant)->postJson("/api/v1/periods/{$this->july}/close")->assertForbidden();
});

it('lets an owner reopen, then lock for good', function (): void {
    $as = fn () => $this->actingAsMember($this->owner, $this->tenant);

    $as()->postJson("/api/v1/periods/{$this->july}/close")->assertOk();
    $as()->postJson("/api/v1/periods/{$this->july}/reopen")->assertOk()->assertJsonPath('data.attributes.status', 'open');
    $as()->postJson("/api/v1/periods/{$this->july}/lock")->assertOk()->assertJsonPath('data.attributes.status', 'locked');

    $as()->postJson("/api/v1/periods/{$this->july}/reopen")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_period_transition');
    $as()->postJson("/api/v1/periods/{$this->july}/close")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'invalid_period_transition');
});

it('records each transition in the audit log with before and after (FR-8.1, FR-8.5)', function (): void {
    $as = fn () => $this->actingAsMember($this->owner, $this->tenant);

    $as()->postJson("/api/v1/periods/{$this->july}/close");
    $as()->postJson("/api/v1/periods/{$this->july}/reopen");
    $as()->postJson("/api/v1/periods/{$this->july}/lock");

    $logs = AuditLog::query()->where('auditable_type', 'periods')->where('auditable_id', $this->july)->orderBy('id')->get();

    expect($logs->map(fn (AuditLog $log): array => [$log->event->value, $log->before['status'] ?? null, $log->after['status'] ?? null])->all())
        ->toBe([
            ['closed', 'open', 'closed'],
            ['reopened', 'closed', 'open'],
            ['locked', 'open', 'locked'],
        ])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([$this->owner->id]);
});
