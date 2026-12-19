# Khata — working agreement

Multi-tenant double-entry accounting. Laravel 13 JSON API + Vue 3 SPA, PostgreSQL 16.
The requirements are in [docs/SRS.md](docs/SRS.md); sections are cited by number
(`§3`, `FR-6.2`) in commits and phase plans. This file is the rules for working in
the repo. When the two disagree, stop and ask — do not pick one silently.

## The one rule

No module writes a balance. Every module writes a balanced journal entry, and every
balance is derived from those entries. Code that adds a `balance` column, soft-deletes
a transaction, or updates a posted entry is wrong even if every test passes.

## Ledger invariants (§3) — never weaken these

1. **Balance.** Debits equal credits per entry, in transaction currency and in base
   currency. Enforced in the domain object's constructor *and* by a deferred DB
   constraint trigger. A form request alone is never sufficient.
2. **Immutability.** A posted entry is never updated or deleted. Corrections are
   reversing entries linked by `reversed_entry_id`. No route updates a posted entry;
   `PATCH`/`DELETE` on one returns 422.
3. **Period integrity.** Nothing posts into a closed or locked period. Locking is
   permanent.
4. **Tenant isolation.** Every tenant-owned row carries `tenant_id`. A global scope
   filters reads, an observer sets it on write, and composite foreign keys
   `(tenant_id, x_id) → parent(tenant_id, id)` make a cross-tenant reference fail in
   the database. See [app/Tenancy/](app/Tenancy/).

## Phases (§10)

Work one phase at a time. Do not start a phase until the previous gate passes and the
user has reviewed it. Phases 2 (ledger) and 5 (reconciliation) get a careful human
read — flag anything subtle in those diffs rather than relying on a green suite.

| Phase | Status |
| --- | --- |
| 1. Foundations | done |
| 2. Ledger package | done ([docs/phase-2-review.md](docs/phase-2-review.md)) |
| 3. Chart of accounts and journal UI | done ([docs/phase-3-review.md](docs/phase-3-review.md)) |
| 4. Sales and purchases | done ([docs/phase-4-review.md](docs/phase-4-review.md)) |
| 5. Banking and reconciliation | backend and SPA done — awaiting review ([docs/phase-5-review.md](docs/phase-5-review.md)) |
| 6. Reporting | backend and SPA done — awaiting review ([docs/phase-6-review.md](docs/phase-6-review.md)) |
| 7. Currency, demo data and release | not started |

## Architecture

- **Package boundary.** The accounting core is `packages/ledger`, namespace
  `RaviStack\Ledger`. It must not import anything from `App\` or depend on
  Laravel models from the app. It knows accounts, journals, entries, periods and
  currency — never invoices, bills or bank statements. Its tests run without the
  framework.
- **Controllers** do four things only: authorise, validate via a form request, call
  one action, return a resource.
- **Actions** (`app/Actions/<Domain>/<Verb><Noun>.php`) hold business logic, one public
  `execute()` method each. Only actions open database transactions.
- **Models** hold relationships, casts and scopes. No business rules.
- **Tenant-owned models** use `App\Tenancy\BelongsToTenant`. Their migrations use the
  `$table->tenantScoped()` and `$table->tenantForeignId()` Blueprint macros, which
  create the composite keys.
- **Tenant context** comes from the session (`App\Tenancy\TenantContext`), never from a
  request parameter. Querying a tenant-owned model with no tenant set throws
  `MissingTenantContext` — fail closed. Console code and seeders wrap work in
  `app(TenantContext::class)->runAs($tenant, fn () => ...)`. Never use
  `WithoutModelEvents` in seeders — model events stamp `tenant_id`.
- **Domain rule violations** throw a subclass of `App\Exceptions\DomainRuleViolation`
  (app) or `RaviStack\Ledger\Exceptions\LedgerException` (package), each with a stable
  `code`, rendered as `{ "message", "code" }`. The SPA switches on `code`, never on the
  message. Every code needs an entry in `resources/js/i18n/en.ts` (a test enforces it).

## Posting — how every module writes to the ledger

- Build a `RaviStack\Ledger\Journal\JournalEntry` (use `JournalEntryBuilder` for
  anything with foreign currency, so base amounts are apportioned without rounding
  drift) and hand it to `App\Actions\Journal\PostJournalEntry`. Never insert into
  `journal_entries` / `journal_lines` directly.
- The flow is fixed: insert as draft → insert lines → flip to posted. The database
  triggers depend on it (lines cannot be added to a posted entry).
- `JournalEntryPosted` is dispatched inside the transaction; `ProjectAccountBalances`
  updates `account_period_balances` synchronously. Event discovery is **off**
  (`withEvents(discover: false)`) — register listeners explicitly, or they run twice.
- `account_period_balances` is a cache. `php artisan ledger:balances` checks it against
  the journal (exit 1 on drift); `--rebuild` recomputes it.
- Every action that creates, changes, posts, reverses, closes or locks a record writes
  an audit row with `App\Audit\AuditLogger` inside its own transaction (FR-8.5).
  `audit_logs` is append-only in the database; there is no route that changes it.
- Writes on the tenant route group honour `Idempotency-Key` (`EnforceIdempotency`).
  The SPA's `api` client sends one per write; forms keep theirs across retries.
- Documents (invoices, credit notes, bills, expenses) go draft → posted → void.
  Posting goes through `App\Documents\DocumentPoster`; voiding is a reversal. No
  document stores an amount paid: what is open is derived from active
  `allocations` (`App\Documents\Settlement`). Allocations are append-only and
  written only by `App\Documents\Allocator`, which posts realised FX. Lock the
  source (payment or credit note) before its targets, targets in id order.
- New posting paths (invoice issue, payments, bank matches) must be added to the
  dataset in `tests/Feature/Invariants/ClosedPeriodsRejectPostingsTest.php`.

## Conventions

- `declare(strict_types=1);` in every PHP file (Pint enforces it).
- Money is integer minor units in a `Money` value object, `bigint` + `char(3)` in the
  DB. Never a float. Never a decimal read into a float. Serialised as
  `{ amount, currency, formatted }`.
- Dates are `CarbonImmutable`, stored UTC (`timestamptz`); the tenant timezone is
  applied only at the presentation edge.
- All API routes live under `/api/v1`. Lists paginate (`page`, `per_page` ≤ 200,
  `sort`). Writes accept `Idempotency-Key`.
- Frontend code is feature-foldered: `resources/js/features/<feature>/` with its own
  routes, components, Pinia store and types. Shared primitives in `resources/js/ui/`.
  One store per feature.
- User-facing strings go in translation files.

## Local environment (Windows, no Docker)

Toolchain lives in `C:\Users\ADMIN\devtools` and is on the user PATH:
PHP 8.3 (`php83\`), Composer (`php83\composer.bat`), PostgreSQL 16 (`pgsql16\`, data in
`pgdata\`). Postgres does not auto-start:

```
pg_ctl -D C:\Users\ADMIN\devtools\pgdata -l C:\Users\ADMIN\devtools\pgdata\server.log start
```

Databases `khata` (dev) and `khata_test` (tests) on `localhost:5432`, user and password
`postgres`. The connection pins `timezone=UTC`; the local server's own zone is
Asia/Karachi, and without the pin every `timestamptz` shifts by five hours. Local queue, cache and session use the database driver; Redis is not
installed. Tests run against real PostgreSQL, never SQLite — the invariants depend on
Postgres constraints and triggers.

## Commands — all must pass before a phase gate

```
composer test          # Pest (Unit, Feature, Ledger suites), ~2 min: the invariant
                       # tests post thousands of entries. LEDGER_SEED=<n> replays one.
composer lint          # Pint --test
composer analyse       # PHPStan level 8 (Larastan)
npm run lint           # ESLint
npm run typecheck      # vue-tsc
npm run test           # Vitest
npm run build          # Vite production build
```

CI ([.github/workflows/ci.yml](.github/workflows/ci.yml)) runs the same set and fails on
any one of them.

## Gotchas

- Python on this machine defaults to cp1252. Run scripts with `PYTHONUTF8=1` or pass
  `encoding='utf-8'`, or non-ASCII characters get written as invalid UTF-8.
  Text-mode writes also turn `\n` into CRLF; open with `newline='\n'` (the repo is LF).
- There is no `.env.testing`: `php artisan … --env=testing` falls back to `.env` and
  hits the **dev** database. The test database is set in `phpunit.xml` only; to touch
  it from artisan, prefix `DB_DATABASE=khata_test`. Tests migrate it themselves.
- Some terminals start in a lower-case `d:` working directory. Windows paths are
  case-insensitive but PHP and Node string comparisons are not. `phpstan.neon` sets
  Larastan's `configDirectories` from the working directory, and `npm run test` goes
  through [scripts/vitest.mjs](scripts/vitest.mjs), which re-launches Vitest from the
  canonical-case directory. Without these you get 192 false "`env()` outside config"
  errors, or every Vitest file failing with "reading 'config'".

## Commits

Reference the SRS section or requirement: `FR-2.3: reverse posted entry`. One logical
change per commit. Never commit `.env`.
