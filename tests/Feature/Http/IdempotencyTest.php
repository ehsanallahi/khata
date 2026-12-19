<?php

declare(strict_types=1);

use App\Enums\TenantRole;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\Ledger\LedgerFixtures;

/*
| §7 conventions: "Write endpoints accept an Idempotency-Key header and
| return the original response on a repeat, which matters because a
| double-submitted payment is a real accounting problem."
*/

beforeEach(function (): void {
    $this->owner = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->owner);
    LedgerFixtures::actAs($this->tenant);
});

it('runs a write once and replays its response for the same key', function (): void {
    $send = fn () => $this->actingAsMember($this->owner, $this->tenant)
        ->withHeader('Idempotency-Key', 'entry-1')
        ->postJson('/api/v1/journal-entries', LedgerFixtures::payload());

    $first = $send()->assertCreated();
    $second = $send()->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json())->toBe($first->json())
        ->and($first->headers->has('Idempotent-Replayed'))->toBeFalse()
        ->and(JournalEntry::query()->count())->toBe(1);
});

it('makes a double-clicked post harmless', function (): void {
    $id = $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->json('data.id');

    $post = fn () => $this->actingAsMember($this->owner, $this->tenant)
        ->withHeader('Idempotency-Key', 'post-'.$id)
        ->postJson("/api/v1/journal-entries/{$id}/post");

    $post()->assertOk()->assertJsonPath('data.attributes.entry_number', 1);
    // Without the key this would be 422 entry_not_draft.
    $post()->assertOk()->assertJsonPath('data.attributes.entry_number', 1)->assertHeader('Idempotent-Replayed', 'true');
});

it('refuses the same key for a different request', function (): void {
    $as = fn () => $this->actingAsMember($this->owner, $this->tenant)->withHeader('Idempotency-Key', 'k');

    $as()->postJson('/api/v1/journal-entries', LedgerFixtures::payload(1_000))->assertCreated();
    $as()->postJson('/api/v1/journal-entries', LedgerFixtures::payload(2_000))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'idempotency_key_reused');

    expect(JournalEntry::query()->count())->toBe(1);
});

it('replays a domain refusal too', function (): void {
    $payload = LedgerFixtures::payload();
    $payload['lines'][1]['credit'] = 1;
    $send = fn () => $this->actingAsMember($this->owner, $this->tenant)
        ->withHeader('Idempotency-Key', 'bad')
        ->postJson('/api/v1/journal-entries', $payload);

    $send()->assertUnprocessable()->assertJsonPath('code', 'unbalanced_entry');
    $send()->assertUnprocessable()->assertJsonPath('code', 'unbalanced_entry')->assertHeader('Idempotent-Replayed', 'true');
});

it('releases the key when the request was not allowed', function (): void {
    $viewer = LedgerFixtures::member($this->tenant, TenantRole::Viewer);

    $this->actingAsMember($viewer, $this->tenant)
        ->withHeader('Idempotency-Key', 'nope')
        ->postJson('/api/v1/journal-entries', LedgerFixtures::payload())
        ->assertForbidden();

    expect(DB::table('idempotency_keys')->count())->toBe(0);
});

it('tells a concurrent duplicate to retry', function (): void {
    $payload = LedgerFixtures::payload();
    DB::table('idempotency_keys')->insert([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->owner->id,
        'key' => 'busy',
        'request_hash' => hash('sha256', "POST\napi/v1/journal-entries\n".json_encode($payload)),
    ]);

    $this->actingAsMember($this->owner, $this->tenant)
        ->withHeader('Idempotency-Key', 'busy')
        ->postJson('/api/v1/journal-entries', $payload)
        ->assertStatus(409)
        ->assertJsonPath('code', 'idempotency_key_in_flight');

    expect(JournalEntry::query()->count())->toBe(0);
});

it('scopes keys to the user', function (): void {
    $accountant = LedgerFixtures::member($this->tenant, TenantRole::Accountant);

    foreach ([$this->owner, $accountant] as $user) {
        $this->actingAsMember($user, $this->tenant)
            ->withHeader('Idempotency-Key', 'shared')
            ->postJson('/api/v1/journal-entries', LedgerFixtures::payload())
            ->assertCreated()
            ->assertHeaderMissing('Idempotent-Replayed');
    }

    expect(JournalEntry::query()->count())->toBe(2);
});

it('writes every time without a key', function (): void {
    $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->assertCreated();
    $this->actingAsMember($this->owner, $this->tenant)->postJson('/api/v1/journal-entries', LedgerFixtures::payload())->assertCreated();

    expect(JournalEntry::query()->count())->toBe(2);
});

it('rejects an over-long key', function (): void {
    $this->actingAsMember($this->owner, $this->tenant)
        ->withHeader('Idempotency-Key', str_repeat('k', 256))
        ->postJson('/api/v1/journal-entries', LedgerFixtures::payload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['idempotency_key']);
});
