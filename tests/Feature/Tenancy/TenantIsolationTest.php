<?php

declare(strict_types=1);

use App\Models\Tenant;
use App\Tenancy\Exceptions\CrossTenantWrite;
use App\Tenancy\Exceptions\MissingTenantContext;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Tenancy\Probe;
use Tests\Support\Tenancy\ProbeSchema;

/*
| SRS §3 invariant 4: every tenant-owned row carries tenant_id; a global scope
| applies it on read, an observer sets it on write, and cross-tenant
| references fail at the database level.
*/

beforeEach(function (): void {
    ProbeSchema::create();

    $this->context = app(TenantContext::class);
    $this->tenantA = Tenant::factory()->create();
    $this->tenantB = Tenant::factory()->create();

    $this->probeA = $this->context->runAs($this->tenantA, fn () => Probe::query()->create(['label' => 'a']));
    $this->probeB = $this->context->runAs($this->tenantB, fn () => Probe::query()->create(['label' => 'b']));
});

describe('reads', function (): void {
    it('returns only the current tenant\'s rows', function (): void {
        $labels = $this->context->runAs($this->tenantA, fn () => Probe::query()->pluck('label')->all());

        expect($labels)->toBe(['a']);
    });

    it('cannot find another tenant\'s row by id', function (): void {
        $found = $this->context->runAs($this->tenantA, fn () => Probe::query()->find($this->probeB->id));

        expect($found)->toBeNull();
    });

    it('fails closed when no tenant is in context', function (): void {
        Probe::query()->count();
    })->throws(MissingTenantContext::class);

    it('restores the previous context after runAs, even when the callback throws', function (): void {
        $this->context->set($this->tenantA);

        try {
            $this->context->runAs($this->tenantB, fn () => throw new RuntimeException('boom'));
        } catch (RuntimeException) {
        }

        expect($this->context->id())->toBe($this->tenantA->id);
    });
});

describe('writes', function (): void {
    it('stamps tenant_id from the context on create', function (): void {
        expect($this->probeA->tenant_id)->toBe($this->tenantA->id)
            ->and($this->probeB->tenant_id)->toBe($this->tenantB->id);
    });

    it('refuses to create a row for a different tenant', function (): void {
        $this->context->runAs(
            $this->tenantA,
            fn () => Probe::query()->create(['label' => 'x', 'tenant_id' => $this->tenantB->id]),
        );
    })->throws(CrossTenantWrite::class);

    it('refuses to move a row to another tenant', function (): void {
        $this->context->runAs($this->tenantA, function (): void {
            $probe = Probe::query()->findOrFail($this->probeA->id);
            $probe->tenant_id = $this->tenantB->id;
            $probe->save();
        });
    })->throws(CrossTenantWrite::class);

    it('refuses to create with no tenant in context', function (): void {
        Probe::query()->create(['label' => 'orphan']);
    })->throws(MissingTenantContext::class);
});

describe('database constraints (hold even against raw SQL)', function (): void {
    it('accepts a child that references a parent in the same tenant', function (): void {
        DB::table('probe_children')->insert([
            'tenant_id' => $this->tenantA->id,
            'probe_id' => $this->probeA->id,
        ]);

        expect(DB::table('probe_children')->count())->toBe(1);
    });

    it('rejects a child that references a parent in another tenant', function (): void {
        DB::table('probe_children')->insert([
            'tenant_id' => $this->tenantA->id,
            'probe_id' => $this->probeB->id,
        ]);
    })->throws(QueryException::class, 'foreign key');

    it('rejects a cross-tenant reference in a nullable tenant foreign key', function (): void {
        DB::table('probe_children')->insert([
            'tenant_id' => $this->tenantA->id,
            'probe_id' => $this->probeA->id,
            'optional_probe_id' => $this->probeB->id,
        ]);
    })->throws(QueryException::class, 'foreign key');

    it('rejects a tenant-owned row for a tenant that does not exist', function (): void {
        DB::table('probes')->insert(['tenant_id' => 999_999, 'label' => 'ghost']);
    })->throws(QueryException::class, 'foreign key');

    it('rejects an invalid base currency on a tenant', function (): void {
        Tenant::factory()->create(['base_currency' => 'usd']);
    })->throws(QueryException::class, 'tenants_base_currency_iso');

    it('rejects a fiscal year start month outside 1–12', function (): void {
        Tenant::factory()->create(['fiscal_year_start_month' => 13]);
    })->throws(QueryException::class, 'tenants_fiscal_month_range');
});
