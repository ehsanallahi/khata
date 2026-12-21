# Khata

Multi-tenant double-entry bookkeeping for small businesses: invoices, bills,
bank reconciliation and financial statements, all derived from a real ledger.
Laravel 13 JSON API, Vue 3 + TypeScript SPA, PostgreSQL 16.

**Live demo: [khata-00rw.onrender.com](https://khata-00rw.onrender.com)**.
The sign-in page lists the demo logins (viewer, accountant, owner), and the
demo company is reset every night. It runs on a free plan, so the first visit
after a quiet spell can take about a minute while the server wakes.
Deployment: [docs/DEPLOY.md](docs/DEPLOY.md) for your own server,
[docs/DEPLOY-RENDER-FREE.md](docs/DEPLOY-RENDER-FREE.md) for the free demo.

Requirements: [docs/SRS.md](docs/SRS.md). Working agreement: [CLAUDE.md](CLAUDE.md).

## The ledger invariants

The system is defined by one sentence: **no module writes a balance.** Every
module writes a balanced journal entry, and every balance is derived from those
entries. Four invariants hold that up, and each is enforced in the database as
well as in code, so they survive a bug in the application layer or a raw SQL
statement.

| # | Invariant | Enforced by |
| --- | --- | --- |
| 1 | **Balance.** Each entry's debits equal its credits, in base currency, and in transaction currency when all lines share one. | `JournalEntry` constructor; deferred constraint triggers on `journal_entries` and `journal_lines` |
| 2 | **Immutability.** A posted entry is never updated or deleted; corrections are reversing entries. | No update route (422 `entry_not_draft`); `BEFORE UPDATE/DELETE` triggers on entries and lines |
| 3 | **Period integrity.** Nothing posts into a closed or locked period; locking is permanent. | `Poster` checks the period; a trigger checks it again on the draft → posted flip; locked periods cannot change |
| 4 | **Tenant isolation.** Every tenant-owned row carries `tenant_id`, and cross-tenant references are impossible. | Global scope (reads), observer (writes), composite foreign keys `(tenant_id, x_id) → parent(tenant_id, id)` |

The invariant tests from SRS §9 live in [tests/Feature/Invariants/](tests/Feature/Invariants/)
and [packages/ledger/tests/RoundingNeverLeaksTest.php](packages/ledger/tests/RoundingNeverLeaksTest.php).
The random ones print their seed; `LEDGER_SEED=<n>` replays a run.

Tenant isolation fails closed: querying tenant-owned data with no tenant in
context throws instead of returning every tenant's rows. The tenant comes from
the session, never from a request parameter. A route-driven test fails if a new
tenant-scoped route ships without a cross-tenant access test.

## Status

| Phase | Scope | State |
| --- | --- | --- |
| 1 | Foundations: toolchain, Postgres, Sanctum SPA auth, tenancy, CI | Done |
| 2 | Ledger package: money, accounts, periods, entries, posting, DB constraints | Done |
| 3 | Chart of accounts and journal UI, period close, trial balance, audit log | Done |
| 4 | Sales and purchases: invoices, credit notes, bills, expenses, payments | Done |
| 5 | Banking and reconciliation: statement import, matching rules | Done |
| 6 | Reporting: financial statements and exports | Done |
| 7 | Currency, demo data and release | In progress |

## Setup (Windows, no Docker)

Prerequisites: PHP 8.3 with `pdo_pgsql`, `intl`, `mbstring`, `zip`; Composer 2;
PostgreSQL 16; Node 24.

```sh
# 1. Databases
psql -h localhost -U postgres -c "create database khata;" -c "create database khata_test;"

# 2. App
composer setup           # install, .env, key, migrate, npm install, build
php artisan db:seed      # demo tenant with twelve months of history (~35 s)

# 3. Run (every time)
pg_ctl -D C:\Users\ADMIN\devtools\pgdata -l C:\Users\ADMIN\devtools\pgdata\server.log start
php artisan serve        # API + SPA at http://localhost:8000
npm run dev              # Vite, in a second terminal
```

Open http://localhost:8000 and sign in as `owner@khata.test` / `password`
(also `accountant@khata.test` and `viewer@khata.test`, same password, to see
the role split).

### The demo in ninety seconds

The seeder builds Demo Trading Co: 40 customers, 300 invoices and 200 bills
over the last twelve months, all posted through the real ledger.

- **Banking → Reconciliation.** The month before last is reconciled and
  finalised. Last month's statement is imported with nothing matched: take
  the suggested matches, let the bank rule categorise the fee, create an
  entry for the deposit the books don't have, and finalise once the
  difference reaches zero.
- **Reports.** The trial balance nets to zero. The balance sheet shows
  retained earnings from the fiscal year that has been closed. Aged
  receivables has overdue invoices in every bucket.
- **Berlin Optik GmbH** is invoiced in EUR and pays into the USD account, so
  its payments show a bank amount and realised FX on the FX gain/loss
  account.
- **Settings → Periods.** Close a month, revalue foreign balances at a month
  end, or close a fiscal year (owner only).

Troubleshooting:

- `npm run start` fails with *Missing script: "start"*: there is no start
  script. Use `php artisan serve` plus `npm run dev` as above.
- Connection refused on port 5432: Postgres is not running (it does not
  auto-start); run the `pg_ctl … start` line.
- Blank page or missing assets: `npm run dev` is not running; or run
  `npm run build` once to serve built assets without Vite.

`.env.example` expects Postgres on `localhost:5432` with user and password
`postgres`. Local queue, cache and session use the database driver.

For a screen-by-screen tour, see [docs/USER-GUIDE.md](docs/USER-GUIDE.md).
For production, see [docs/DEPLOY.md](docs/DEPLOY.md).

## Checks

All of these run in CI and must pass:

```sh
composer test        # Pest against PostgreSQL (never SQLite), ~5 min with the demo-seeder test
composer lint        # Pint
composer analyse     # PHPStan level 8
npm run lint         # ESLint
npm run typecheck    # vue-tsc
npm run test         # Vitest
npm run build        # type-check + Vite production build
```

## Layout

```
app/Actions/        business logic, one execute() per class; the only place transactions open
app/Tenancy/        TenantContext, scope, observer, Blueprint macros for composite keys
packages/ledger/    RaviStack\Ledger — the accounting core, no dependency on the app
resources/js/
  features/<name>/  routes, components, Pinia store and types per feature
  ui/               shared primitives
  lib/              API client, error mapping
tests/Feature/      HTTP and database tests (Postgres)
```
