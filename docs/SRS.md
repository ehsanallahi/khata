# Khata — Software Requirements Specification

Multi-tenant double-entry accounting application. Laravel 13 + Vue 3.

The working agreement, stack and invariants are in `CLAUDE.md` at the repo root.
This document is the requirements. Sections are referenced by number in commit
messages and in the phase plans.

---

## 1. Product overview and scope

Khata is a multi-tenant bookkeeping application for small businesses: a business
owner issues invoices, records expenses, reconciles a bank statement, and reads
financial statements that are derived from a real double-entry ledger rather
than from summed transaction rows.

The product exists as a portfolio artifact. Every scope decision below favours
depth in the accounting core over breadth of features, because the core is what
demonstrates engineering judgement.

### In scope

| Module | What it covers |
| --- | --- |
| Chart of accounts | Hierarchical, per-tenant, seeded from a template, user-editable |
| Journal | Manual entries plus automatic entries posted by every other module |
| Sales | Customers, invoices, credit notes, payments received |
| Purchases | Vendors, bills, expenses with receipt attachments, payments made |
| Banking | Bank accounts, CSV statement import, reconciliation workspace |
| Reporting | Trial balance, profit and loss, balance sheet, aged receivables and payables, general ledger, account statement |
| Tax | Tax rates per line item, a tax summary report |
| Multi-currency | Foreign-currency invoices and bills, historical rates, realised gain and loss on settlement |
| Administration | Tenant settings, fiscal year, period locking, users and roles, audit log |

### Out of scope

Payroll, fixed-asset depreciation schedules, inventory valuation, budgeting,
project costing, government e-filing integrations, live bank feeds, and a mobile
application. Each of these is a product in its own right and none of them
demonstrates anything the modules above do not.

### The one sentence that defines the system

No module writes a balance. Every module writes a balanced journal entry, and
every balance in the system is derived from those entries.

---

## 2. Tech stack and architecture decisions

Laravel 13 serving a JSON API, Vue 3 single-page application consuming it,
PostgreSQL for storage. The API and the SPA live in one repository but are
separate applications: the SPA is not Blade-rendered and Laravel returns no HTML
except the single bootstrap view.

| Concern | Choice | Reason |
| --- | --- | --- |
| Backend | Laravel 13, PHP 8.3 | Strict types everywhere, `declare(strict_types=1)` in every file |
| Frontend | Vue 3 Composition API, TypeScript, Vite | Type safety across the API boundary via generated types |
| Database | PostgreSQL 16 | Numeric precision, partial indexes, row-level constraints |
| State | Pinia | One store per domain module |
| Routing | Vue Router, history mode | Laravel catch-all route returns the SPA shell |
| Auth | Laravel Sanctum, SPA cookie mode | Same-origin, no token storage in JavaScript |
| Queue | Database driver locally; Redis and Horizon in production (Horizon needs `pcntl`, which Windows lacks) | PDF rendering, report generation, recurring invoices, reminders |
| Testing | Pest for PHP, Vitest for the SPA | Pest datasets suit the invariant tests in section 8 |
| Money | Integer minor units in a `Money` value object | Never a float, never a decimal column read into a float |
| Dates | Immutable `CarbonImmutable`, UTC in storage | Tenant timezone applied at the presentation edge |

### Package boundary

The accounting core is a separate Composer package under `packages/ledger`,
namespace `RaviStack\Ledger`, autoloaded by the application but with no
dependency on it. The package knows about accounts, journals, entries, periods
and currency. It does not know what an invoice is.

The application layer knows about invoices, bills and bank statements, and
translates each business event into a journal entry it hands to the package.
This boundary is the point of the exercise: it is what lets the ledger be
reused, and it forces a clean domain model because the package cannot reach for
an Eloquent model that belongs to the app.

### Layering inside the application

Controllers are thin and do four things: authorise, validate through a form
request, call an action class, return a resource. Business logic lives in
single-purpose action classes under `app/Actions`, each with one public
`execute` method. Eloquent models hold relationships, casts and scopes — never
business rules. Nothing outside an action class opens a database transaction.

---

## 3. Core domain model — the double-entry ledger engine

The engine has five concepts and four invariants. Everything else in the system
is an adapter that produces input for it.

### Concepts

**Account** — a node in the chart of accounts with a code, a name, and one of
five types: asset, liability, equity, income, expense. Type fixes the normal
balance: asset and expense are debit-normal, the rest credit-normal. An account
may have a parent; only leaf accounts may be posted to.

**Journal entry** — a dated, immutable group of two or more lines, with a
description, a reference, and a source identifying what created it (`manual`,
`invoice:41`, `bill:12`, `bank_rule:3`). An entry is either draft or posted.
Only posted entries affect balances.

**Journal line** — an entry line carrying an account, a debit amount, a credit
amount, an optional dimension, and the foreign-currency pair when applicable.
Exactly one of debit or credit is non-zero.

**Period** — a fiscal month belonging to a fiscal year, with a status of open,
closed, or locked. The fiscal year start month is a tenant setting and need not
be January.

**Money** — an amount in minor units plus a currency code. Immutable, with
`add`, `subtract`, `multiply`, `allocate` and comparison methods. `allocate`
splits an amount across ratios without losing or inventing a minor unit; this is
what tax and discount apportionment must use.

### Invariants

1. **Balance.** For every entry, the sum of debits equals the sum of credits, in
   the entry's currency and, when currencies differ across lines, in the
   tenant's base currency after conversion. An entry that does not balance
   cannot be persisted — this is enforced in the domain object's constructor and
   again by a database constraint, not only in a form request.
2. **Immutability.** A posted entry is never updated and never deleted. A
   correction is a new entry that reverses the original, linked by
   `reversed_entry_id`, dated in an open period. The application exposes no
   route that updates a posted entry.
3. **Period integrity.** No entry may be posted into a closed or locked period.
   Closing a period is a tenant action that is reversible by an administrator;
   locking is not.
4. **Tenant isolation.** Every account, entry and line carries a tenant id. A
   global scope applies it on read and a model observer sets it on write.
   Cross-tenant references fail a database-level check, so a bug in the scope
   cannot silently leak data.

### Posting

A posting is a single database transaction that creates the entry, creates its
lines, validates the invariants, and marks the entry posted. Nothing partial
survives a failure. Balances are never stored as columns on the account;
`Account::balanceAsOf($date)` sums posted lines, and a materialised
`account_period_balances` table maintained by a listener serves reporting at
scale. The materialised table is a cache and is rebuildable from the journal by
an artisan command — correctness lives in the journal alone.

### Multi-currency

A transaction currency and a base currency are recorded on every foreign line,
with the rate used. An invoice issued at one rate and settled at another
produces a difference; the settlement posting adds a line to realised foreign
exchange gain or loss so that the entry still balances in base currency.
Unrealised revaluation at period end is a separate reversing entry posted on the
first day of the next period.

### What this rules out

No `balance` column that any code may increment. No soft-deleted transactions.
No endpoint that edits a posted invoice's total. If the implementation produces
any of these, it is wrong regardless of whether the tests pass.

---

## 4. Database schema

Every table below except `tenants` and `users` carries `tenant_id` with a
foreign key and an index, and every money column is `bigint` in minor units
paired with a `char(3)` currency column. Timestamps are `timestamptz`.

### Core ledger

```
tenants            id, name, slug, base_currency, fiscal_year_start_month, timezone, settings jsonb
users              id, name, email, password, created_at
tenant_user        tenant_id, user_id, role (owner|accountant|viewer)

accounts           id, tenant_id, parent_id nullable, code, name,
                   type (asset|liability|equity|income|expense),
                   subtype, currency nullable, is_postable bool, is_archived bool
                   unique (tenant_id, code); index (tenant_id, type)

fiscal_years       id, tenant_id, starts_on, ends_on, status (open|closed)
periods            id, tenant_id, fiscal_year_id, starts_on, ends_on,
                   status (open|closed|locked)
                   unique (tenant_id, starts_on)

journal_entries    id, tenant_id, period_id, entry_number, entry_date,
                   description, source_type, source_id,
                   reversed_entry_id nullable, status (draft|posted),
                   posted_at, created_by
                   unique (tenant_id, entry_number); index (tenant_id, entry_date)

journal_lines      id, tenant_id, journal_entry_id, account_id, line_number,
                   debit_minor bigint default 0, credit_minor bigint default 0,
                   currency, base_debit_minor, base_credit_minor, fx_rate numeric(18,8),
                   memo, dimension_id nullable
                   check ((debit_minor = 0) <> (credit_minor = 0))
                   check (debit_minor >= 0 and credit_minor >= 0)
                   index (tenant_id, account_id, journal_entry_id)

account_period_balances  tenant_id, account_id, period_id,
                   opening_minor, debit_minor, credit_minor, closing_minor
                   primary key (tenant_id, account_id, period_id)
```

The balance invariant is additionally enforced by a deferred constraint trigger
on `journal_lines` that, at transaction commit, rejects any posted entry whose
base debits and base credits differ.

### Sales and purchases

```
customers          id, tenant_id, name, email, billing_address jsonb,
                   currency, payment_terms_days, receivable_account_id
vendors            id, tenant_id, name, email, currency, payable_account_id

invoices           id, tenant_id, customer_id, number, issue_date, due_date,
                   currency, fx_rate, subtotal_minor, tax_minor, total_minor,
                   amount_paid_minor, status (draft|sent|partial|paid|void),
                   journal_entry_id nullable, notes
                   unique (tenant_id, number)
invoice_lines      id, invoice_id, description, quantity numeric(14,4),
                   unit_price_minor, tax_rate_id nullable,
                   line_total_minor, income_account_id

bills              mirrors invoices, with vendor_id and expense_account_id per line
credit_notes       id, tenant_id, customer_id, invoice_id nullable, ... journal_entry_id

payments           id, tenant_id, direction (received|made), party_type, party_id,
                   payment_date, bank_account_id, currency, fx_rate,
                   amount_minor, method, reference, journal_entry_id
payment_allocations payment_id, allocatable_type (invoice|bill), allocatable_id,
                   amount_minor
```

A payment is never tied to one invoice directly. It allocates across many, and
the sum of its allocations may be less than the payment, leaving the remainder
as a customer credit.

### Banking and tax

```
bank_accounts      id, tenant_id, name, account_id (the ledger account),
                   currency, opening_balance_minor, last_reconciled_on

bank_statements    id, tenant_id, bank_account_id, imported_at, filename,
                   period_start, period_end, imported_by
bank_statement_lines id, tenant_id, bank_statement_id, transaction_date,
                   description, reference, amount_minor (signed),
                   running_balance_minor nullable, import_hash,
                   status (unmatched|matched|excluded),
                   matched_journal_entry_id nullable
                   unique (tenant_id, bank_account_id, import_hash)

bank_rules         id, tenant_id, bank_account_id nullable, priority,
                   match_field, match_operator, match_value,
                   target_account_id, set_description

tax_rates          id, tenant_id, name, rate numeric(7,4), is_compound,
                   collected_account_id, paid_account_id, effective_from
exchange_rates     id, tenant_id nullable, base, quote, rate numeric(18,8), rate_date
                   unique (base, quote, rate_date)

attachments        id, tenant_id, attachable_type, attachable_id, disk, path,
                   original_name, mime, size_bytes, uploaded_by
audit_logs         id, tenant_id, user_id, action, auditable_type, auditable_id,
                   before jsonb, after jsonb, ip, created_at
```

`import_hash` is a digest of date, amount, description and running balance. It
is what makes re-importing an overlapping statement idempotent, which is the
detail most implementations miss.

---

## 5. Functional requirements by module

Requirements are numbered for reference in commit messages and tests.

### FR-1 Chart of accounts

1. On tenant creation, seed a default chart from a template covering the five
   account types, with codes in standard ranges (1000 assets, 2000 liabilities,
   3000 equity, 4000 income, 5000 expenses).
2. Users create, rename, re-parent and archive accounts. An account with posted
   lines cannot be deleted, only archived; archiving hides it from pickers but
   not from reports.
3. An account with children is not postable. Making a postable account a parent
   requires it to have no posted lines.
4. Changing an account's type is forbidden once it has posted lines.
5. The chart renders as a tree with each account's current balance, and exports
   to CSV.

### FR-2 Journal

1. A manual journal entry accepts two or more lines, each with an account and
   either a debit or a credit, and refuses to save unless debits equal credits.
2. Entries save as draft and post as a separate action. Draft entries may be
   edited and deleted freely.
3. A posted entry offers one action: reverse. Reversing creates a mirrored entry
   in the current open period, links both, and marks the original as reversed.
4. The journal list filters by date range, account, source type, amount range
   and free text, and exports to CSV.
5. Each entry shows its source — a link through to the invoice, bill, payment or
   reconciliation that produced it.

### FR-3 Customers and invoices

1. Invoices carry a customer, issue and due dates, currency, line items, per-line
   tax, an optional discount, and notes. Numbering is sequential per tenant with
   a configurable prefix and no gaps.
2. Issuing an invoice posts: debit accounts receivable, credit each line's income
   account, credit tax payable per tax rate. The posting uses `Money::allocate`
   for tax so rounding never breaks the balance.
3. Invoices render to PDF through a queued job and are downloadable and
   emailable.
4. Voiding an invoice posts a reversal; it never deletes the record. A paid
   invoice cannot be voided — it must be credited.
5. A credit note posts the reverse of an invoice, in whole or in part, and may be
   allocated against the original or left as an open credit.
6. Invoice status is derived from allocations, never set by hand.

### FR-4 Vendors, bills and expenses

1. Bills mirror invoices: debit each line's expense account, debit tax
   recoverable, credit accounts payable.
2. An expense is a simplified bill paid immediately from a bank or cash account,
   posting in one step.
3. Receipts attach to bills and expenses as images or PDFs, stored on a
   configurable disk, with the thumbnail shown inline.

### FR-5 Payments

1. A payment records direction, date, bank account, amount, method and
   reference, and allocates across one or more open invoices or bills.
2. Allocation may be partial, and the unallocated remainder is held as a credit
   against the party.
3. A payment in a currency different from the document's produces a realised FX
   gain or loss line so the entry balances in base currency.
4. Deleting a payment is forbidden; it is reversed, which unwinds its
   allocations.

### FR-6 Bank reconciliation

This is the module that distinguishes the application. It must be built
properly.

1. Import a statement from CSV with a column-mapping step the user configures and
   the system remembers per bank account.
2. Duplicate lines, detected by `import_hash`, are skipped with a count reported
   to the user.
3. The reconciliation workspace shows statement lines on one side and
   unreconciled ledger entries on the other, with suggested matches ranked by
   amount equality, date proximity and description similarity.
4. The user confirms a suggested match, matches manually one-to-one or
   many-to-one, splits a statement line across several entries, or creates a new
   entry directly from an unmatched line.
5. Bank rules auto-categorise recurring lines by description pattern, proposing
   an entry the user still confirms.
6. A running difference between the statement closing balance and the ledger
   balance is always visible, and the reconciliation cannot be finalised while it
   is non-zero.
7. Finalising writes a reconciliation record, stamps the lines, and sets
   `last_reconciled_on`. Lines in a finalised reconciliation cannot be rematched
   without unlocking it.

### FR-7 Reports

1. Trial balance for any date range, showing debits, credits and the net, with a
   total row that must be zero.
2. Profit and loss and balance sheet, both with comparative period columns and
   drill-through from any figure to the entries behind it.
3. General ledger and per-account statement with opening balance, movements and
   closing balance.
4. Aged receivables and aged payables in current, 30, 60, 90 and over-90 buckets
   as at any date.
5. Tax summary grouping collected and paid tax by rate for a period.
6. Every report exports to CSV and PDF, and every report is computed from posted
   journal lines only.

### FR-8 Periods, currency and administration

1. Closing a period blocks posting into it and is reversible by an owner;
   locking is permanent and recorded in the audit log.
2. Year-end close posts a closing entry moving income and expense balances to
   retained earnings and opens the next fiscal year.
3. Exchange rates are entered manually or fetched by a scheduled job, stored per
   date, and never overwritten retroactively.
4. Roles: owner does everything, accountant posts and reconciles but cannot lock
   periods or manage users, viewer reads and exports only. Enforced by Laravel
   policies, with the SPA hiding what the policy would refuse.
5. Every create, update, post, reverse, close and lock writes an audit log row
   with before and after state.

### FR-9 Automation

1. Recurring invoices generate on schedule from a template, as drafts by default
   or posted if the template says so.
2. Overdue reminders email on a configurable schedule after the due date.
3. A nightly job rebuilds `account_period_balances` for open periods and reports
   any drift against the journal as a failure, not a silent fix.

---

## 6. Non-functional requirements

| Area | Requirement |
| --- | --- |
| Correctness | A tenant with 100,000 posted lines produces a trial balance that nets to exactly zero, verified by a seeder plus an assertion in CI |
| Performance | Trial balance and P&L return in under 400 ms for 100,000 lines; invoice list paginates server-side; no N+1 queries, enforced by a strict-mode assertion in tests |
| Security | Tenant scope on every query; policies on every route; Sanctum SPA cookies with CSRF; rate limiting on auth routes; uploaded files stored outside the web root and served through a signed, authorised route |
| Auditability | Every state change logged with actor, timestamp and diff; the audit log is append-only and has no delete route |
| Data integrity | Database-level check constraints and a deferred balance trigger, so the invariants hold even against raw SQL |
| Reliability | All posting paths wrapped in a transaction; queued jobs idempotent and safe to retry; failed jobs surfaced in the UI, not only in Horizon |
| Accessibility | Keyboard navigation through every data-entry grid; visible focus; labelled form controls; WCAG AA contrast |
| Localisation | Currency and date formatting driven by tenant settings; all user-facing strings in translation files |
| Developer experience | A native toolchain (PHP 8.3, Composer, PostgreSQL 16, Node), `composer setup` and one seed command give a working app with demo data; README documents the ledger invariants first and the setup second |
| Code quality | PHPStan level 8 and Laravel Pint clean; ESLint and `vue-tsc` clean; CI fails on any of them |

### Demo data

The seeder matters as much as the code, because a reviewer spends ninety seconds
in the app. Seed one tenant with twelve months of history: a chart of accounts,
forty customers, three hundred invoices in mixed states, two hundred bills, a
cash and a bank account, two months of imported statement lines of which some
are already reconciled and some are deliberately left unmatched, and one
foreign-currency customer whose invoices settled at a different rate so the FX
gain account is non-zero. A reviewer should be able to open the reconciliation
screen and immediately have something to do.

---

## 7. API surface

All routes sit under `/api/v1`, return JSON:API-shaped resources, and require an
authenticated session scoped to a tenant resolved from the session rather than
from a request parameter. Money is serialised as an object:
`{ "amount": 125000, "currency": "USD", "formatted": "$1,250.00" }` — never as a
float, never as a pre-formatted string alone.

```
POST   /auth/login                      POST /auth/logout      GET /auth/me

GET    /accounts                        tree or flat via ?format=
POST   /accounts                        PATCH /accounts/{id}   DELETE /accounts/{id}
GET    /accounts/{id}/ledger            ?from=&to=&page=

GET    /journal-entries                 ?from=&to=&account=&source=&q=&page=
POST   /journal-entries                 creates a draft
POST   /journal-entries/{id}/post
POST   /journal-entries/{id}/reverse
PATCH  /journal-entries/{id}            drafts only — 422 on a posted entry
DELETE /journal-entries/{id}            drafts only

GET    /customers    POST /customers    PATCH /customers/{id}
GET    /invoices     POST /invoices     PATCH /invoices/{id}
POST   /invoices/{id}/issue             posts the journal entry
POST   /invoices/{id}/void
POST   /invoices/{id}/send              queues the email
GET    /invoices/{id}/pdf               signed URL to the rendered file

GET    /vendors   /bills   /expenses    same shape as the sales side
POST   /bills/{id}/approve

POST   /payments                        body carries allocations[]
POST   /payments/{id}/reverse

GET    /bank-accounts
POST   /bank-accounts/{id}/statements        multipart CSV upload
POST   /bank-accounts/{id}/statements/preview  returns parsed rows + column guesses
GET    /bank-accounts/{id}/reconciliation      ?statement=
GET    /bank-statement-lines/{id}/suggestions  ranked candidate matches
POST   /bank-statement-lines/{id}/match        { journal_entry_ids: [] }
POST   /bank-statement-lines/{id}/unmatch
POST   /bank-statement-lines/{id}/create-entry
POST   /reconciliations/{id}/finalise

GET    /reports/trial-balance           ?from=&to=
GET    /reports/profit-loss             ?from=&to=&compare=
GET    /reports/balance-sheet           ?as_of=&compare=
GET    /reports/aged-receivables        ?as_of=
GET    /reports/aged-payables           ?as_of=
GET    /reports/tax-summary             ?from=&to=
                                        all accept ?export=csv|pdf

GET    /periods      POST /periods/{id}/close      POST /periods/{id}/lock
POST   /fiscal-years/{id}/close-year
GET    /exchange-rates   POST /exchange-rates
GET    /audit-logs                      ?auditable_type=&auditable_id=&page=
```

### Conventions

Validation failures return 422 with field-keyed errors. A domain rule violation —
posting into a closed period, editing a posted entry, finalising an unbalanced
reconciliation — returns 422 with a stable `code` the SPA can switch on, not a
prose message it has to parse. Authorisation failures return 403. Every list
endpoint paginates with `page` and `per_page`, caps `per_page` at 200, and
supports `sort`. Write endpoints accept an `Idempotency-Key` header and return
the original response on a repeat, which matters because a double-submitted
payment is a real accounting problem.

TypeScript types for every resource are generated from the Laravel resources
into `resources/js/types/api.d.ts` by an artisan command, and CI fails if the
committed file is stale.

---

## 8. Frontend requirements — Vue SPA

The interface is dense and keyboard-first, closer to a desktop accounting
package than to a marketing site. Accountants work in these screens for hours; a
layout optimised for whitespace is the wrong instinct here.

### Structure

A persistent left navigation, a tenant switcher in the header, and a content
area. Feature-based folders under
`resources/js/features/{accounts,journal,sales,purchases,banking,reports,settings}`,
each with its own routes, components, store and types. Shared primitives under
`resources/js/ui`. One Pinia store per feature; no global god store.

### The screens that carry the portfolio

**Journal entry grid** — a table the user drives entirely from the keyboard. Tab
moves across cells, Enter adds a row, account cells are type-ahead comboboxes
searching code and name, debit and credit are mutually exclusive, and a live
footer shows total debits, total credits and the difference in red until it
reaches zero. Save is disabled while unbalanced. This screen is the strongest
single demonstration of frontend skill in the application and deserves
disproportionate effort.

**Reconciliation workspace** — two synchronised columns, statement lines left and
candidate ledger entries right. Selecting a statement line highlights its ranked
suggestions, with the match confidence shown. Confirm with a keystroke. A sticky
header holds the statement balance, the ledger balance and the difference, which
must reach zero before the finalise button enables. Support many-to-one matching
by multi-selecting on the right.

**Report viewer** — a shared shell taking a date range, comparison toggle and
export menu, with each report supplying its own body. Every figure is a
drill-through link opening a side panel of the contributing entries, and from
there through to the source document. One component chain, reused by all six
reports.

**Invoice editor** — line items with inline tax selection, a live-calculating
totals panel, and a preview pane matching the PDF output.

### Behaviour

Optimistic updates only where a rollback is harmless; posting, payment and
reconciliation actions wait for the server. Every destructive or irreversible
action confirms with a dialog naming what will happen. Unsaved-changes guards on
every editor route. Loading states are skeletons of the eventual layout, not
spinners. Errors from the API map by `code` to a specific message, with a
generic fallback.

Charts are limited to two on the dashboard — revenue and expenses by month, and
cash position over time — drawn from a reporting endpoint, not computed in the
browser. Resist adding more; a dashboard of decorative charts reads as padding.

---

## 9. Testing requirements

The test suite is part of the portfolio. A reviewer who opens `tests/` and finds
invariant tests on an accounting engine learns more about the candidate than the
application screenshots do.

### Invariant tests — the ones that matter

1. **Every entry balances.** A Pest test that generates a thousand random entries
   through the public posting API and asserts debits equal credits on each, in
   transaction currency and base currency.
2. **The trial balance nets to zero.** Run the full demo seeder, then assert the
   trial balance total is exactly zero. Run it again after a hundred random
   reversals, voids and credit notes.
3. **The accounting equation holds.** Assets equal liabilities plus equity plus
   income minus expenses, as at every month end in the seeded year.
4. **Derived balances match the journal.** For every account,
   `account_period_balances` closing equals the sum of posted lines up to that
   period's end. This is the test that catches a stale cache.
5. **Rounding never leaks.** A property test over tax allocation: for random
   totals and rate combinations, the sum of allocated parts equals the whole
   exactly.
6. **Posted entries are immutable.** Assert that `PATCH` and `DELETE` on a posted
   entry return 422, and that no code path other than reversal mutates one.
7. **Closed periods reject postings.** Every module's posting path is asserted
   against a closed period.
8. **Tenants are isolated.** For every resource route, a user of tenant A
   receives 404 or 403 for tenant B's record. Drive this from a dataset over the
   route list so a new route cannot be added without a test.
9. **Import is idempotent.** Importing the same statement twice creates the same
   number of lines as importing it once.

### Coverage expectations

The `packages/ledger` package is unit-tested near completely and has no framework
dependency in its tests. Application modules are feature-tested through HTTP.
The SPA has Vitest unit tests on the money formatter, the balance calculation in
the journal grid, and the match-suggestion ranking, plus a small Playwright suite
covering three journeys: issue an invoice and see it in the trial balance, record
a payment and watch the invoice status change, and reconcile a statement line end
to end.

CI runs Pest, Vitest, Playwright, PHPStan level 8, Pint and `vue-tsc` on every
push, and fails on any one of them.

---

## 10. Build phases and milestones

Work one phase at a time. Do not start a phase before the previous gate passes.

| Phase | Scope | Gate |
| --- | --- | --- |
| 1. Foundations | Native toolchain, Postgres, Sanctum auth, tenancy scope, CI pipeline | A green empty suite and a passing tenant-isolation test |
| 2. Ledger package | Money, accounts, periods, entries, posting service, DB constraints | All nine invariant tests in section 9 pass |
| 3. Chart of accounts and journal UI | Account tree, keyboard entry grid, reversal, period close | A manual entry posts and appears in a trial balance |
| 4. Sales, purchases and payments | Invoices, bills, credit notes, allocations, PDF, attachments | An invoice issued, part-paid and credited still balances |
| 5. Banking and reconciliation | CSV import, dedupe, suggestions, rules, matching workspace | A statement reconciles to zero difference end to end |
| 6. Reporting | Six reports, comparatives, drill-through, CSV and PDF export | Every report reconciles to the journal at 100,000 lines |
| 7. Currency, demo data and release | FX settlement, year-end close, twelve-month seeder, README, deploy | Clone to reconciled statement in five minutes |

The order is deliberate. The ledger package is built second, before any
user-facing feature, because every later module depends on its posting contract —
reordering so that invoices come first produces an invoice module that writes its
own totals and has to be rewritten.

Phases 2 and 5 are where an implementation is most likely to cut corners. The
invariant enforcement and the matching algorithm are the two places where
plausible-looking code can be quietly wrong. Those diffs deserve a careful human
read rather than trust in a green suite alone.

---

## Revision history

| Date | Change |
| --- | --- |
| 2026-12-19 | Laravel 11 → Laravel 13. Every 11.x release carries unpatched security advisories (end of life), and Composer refuses to install them. The architecture is unchanged. |
| 2026-12-19 | Docker dropped from local development in favour of a native toolchain on Windows. Local queue and cache use the database driver; Redis and Horizon remain the production choice. |
