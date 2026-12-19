# Phase 3 review guide: chart of accounts and journal UI

Gate (SRS §10): *a manual entry posts and appears in a trial balance.*
`tests/Feature/Reports/TrialBalanceApiTest.php` runs that flow through HTTP the way
the SPA does: save a draft, see it absent from the trial balance, post it, see both
lines with totals netting to zero. Phase 3 changes one thing in the posting path
(item 1 below). Everything else sits around the ledger, not inside it.

## Read these closely

1. **Posting now key-share-locks its accounts.** This is in
   `app/Ledger/Adapters/EloquentAccounts.php`, the one change to the Phase 2 posting
   path. An account must not gain a child, or be archived, while a posting that just
   checked it is in flight (FR-1.3). The account actions take `FOR UPDATE`, which
   conflicts with key share. Key share does not conflict with the projector's
   `FOR NO KEY UPDATE`, so two postings to one account still do not deadlock. The
   lock and the read are separate statements on purpose. Under READ COMMITTED the read
   then takes a fresh snapshot after any wait, so it sees a child committed meanwhile.
   This is argued from Postgres lock semantics, not tested: there is still no
   multi-connection test.

2. **Audit log** (`app/Audit/`, migration `2026_12_20_000100`). Every journal,
   account and period action writes its row inside its own transaction. So a row
   exists exactly when the change committed.
   - `audit_logs` refuses UPDATE, DELETE and TRUNCATE through a trigger. The test
     tries all three through raw SQL.
   - `auditable_type` stores the API type (`journal-entries`), not a PHP class.
   - A reversal writes two rows: `reversed` on the original, which is otherwise
     untouched, and `posted` on the mirror entry.

3. **Idempotency** (`app/Http/Middleware/EnforceIdempotency.php`). Each key is
   scoped to one user and one tenant.
   - **Claim:** the key is claimed by an insert that commits before the request
     runs. A concurrent duplicate gets 409 `idempotency_key_in_flight`; it is not
     run a second time.
   - **Mismatch:** the same key with a different method, path or body gets 422
     `idempotency_key_reused`.
   - **Replay:** only 2xx and 422 responses are stored and replayed. A 403, a 404
     or a 500 releases the key, so the client can retry.
   - **Known gap:** if the process dies after the action commits but before the
     response is recorded, the key stays in flight until the daily prune (24 h).
     Retries get 409 rather than a second write: safe, but unhelpful for a day.

4. **CSV exports** escape cells that start with `=`, `+`, `-`, `@`, tab or CR
   (CSV injection), but leave numeric cells such as `-125.00` alone. Descriptions
   and memos are user text.

5. **Trial balance semantics.** With no `from`, it is cumulative up to `to` (the
   classic trial balance as at a date). With `from`, it shows only that range's
   movements. Phase 2's query required `from`. The invariant tests still pass
   both ways.

## Decisions the SRS left open (say if you disagree)

| Decision | Why |
| --- | --- |
| A sub-account must have its parent's type | Roll-ups would otherwise add debit-normal and credit-normal balances together |
| System accounts (AR, AP, tax, retained earnings, FX) can be renamed, but not archived, retyped, re-subtyped or deleted | Phases 4 and 7 post to them by role |
| An account's currency cannot change once it has posted lines | Existing lines would be in a currency it now refuses |
| Archiving a parent requires its children archived first | Otherwise active accounts sit under a hidden header |
| Owners and accountants close periods; only owners reopen and lock | FR-8.1 says reopening is an owner's; FR-8.4 keeps locking from accountants; closing is unassigned |
| Added `POST /periods/{id}/reopen` | Not in the §7 route list, but FR-8.1 requires close to be reversible |
| `GET /accounts` is not paginated | A chart is a few hundred rows, and a paginated tree cannot render. Every other list paginates |
| The entry grid works in base currency only | The API already takes FX lines; the FX entry UI belongs with phase 7's FX work |

## The SPA

- **Journal grid** (`resources/js/features/journal/EntryGrid.vue`):
  - **Keys:** Tab moves across cells, Enter inserts a row, Ctrl+Delete removes one.
  - **Accounts:** account cells are type-ahead comboboxes.
  - **Amounts:** debit and credit are exclusive on a line. An empty amount cell
    offers the balancing figure.
  - **Footer:** the totals stay exact past 2^53 (bigint). The difference shows in
    red until it is zero.
  - **Tests:** the logic lives in `grid.ts`, which `grid.test.ts` covers.
    `EntryGrid.test.ts` drives the keyboard.
- **Posting needs confirmation.** "Save and post" saves the draft, asks, then posts.
  If posting fails (for example, the period is closed), the draft is kept and the
  error stays on screen.
- **Unsaved changes** are guarded on route leave and on tab close.
- **Roles:** the session store has `canWrite` and `isOwner`, which hide actions the
  policy would refuse. The server still decides.
- **Money** (`lib/money.ts`) never becomes a float. Parsing is string to bigint;
  formatting puts Intl's whole-unit digits together with a string fraction.

## Not done in this phase

- **TypeScript types generated from the Laravel resources** (§7, with a CI
  staleness check). The types are written by hand per feature. A generator worth
  having needs a schema on each resource. It should come before phase 4 adds a
  dozen more resources.
- **Playwright:** all three §9 journeys need invoices or reconciliation (phases
  4–5).
- **Opening the next fiscal year.** There is no route yet. A tenant can post up to
  the end of the fiscal year it was created in. Year-end close, which opens the
  next year, is FR-8.2 in phase 7. Phase 4 needs at least an "open next year"
  action if the demo runs past December.
- **Report shell:** the drill-through side panel and the shared report viewer are
  phase 6. For now each trial balance account links to its ledger.

## Mistakes made in this phase

- **The dev database was wiped.** `php artisan migrate:fresh --env=testing` ran
  against the dev database, because there is no `.env.testing`. Re-seeded, and the
  trap is now in CLAUDE.md under Gotchas.
- **Line endings:** files edited with Python on Windows came out with CRLF endings.
  All are back to LF; noted in CLAUDE.md.
- **Flaky local checks, caused by drive-letter case.** Some runs of `composer analyse`
  and `npm run test` failed when the working directory came in as lower-case `d:`.
  Fixes: `configDirectories` in `phpstan.neon`, and a launcher at
  `scripts/vitest.mjs` that `npm run test` now uses. CI runs on Linux and never had
  the problem.
