# Phase 2 review guide — the ledger

SRS §10 says phase 2 is one of the two places where plausible-looking code can be
quietly wrong, and that the diff deserves a careful human read rather than trust in
a green suite. This is where to look, in order of risk.

## Gate status

| SRS §9 invariant test | Where | State |
| --- | --- | --- |
| 1. Every entry balances | `tests/Feature/Invariants/EveryEntryBalancesTest.php` | Pass: 1,000 random entries incl. FX, plus raw-SQL bypass attempts |
| 2. Trial balance nets to zero | `tests/Feature/Invariants/TrialBalanceNetsToZeroTest.php` | Pass, against random postings. Re-run against the demo seeder in phase 7 |
| 3. Accounting equation holds | `tests/Feature/Invariants/AccountingEquationTest.php` | Pass at all 12 month ends |
| 4. Derived balances match journal | `tests/Feature/Invariants/DerivedBalancesMatchJournalTest.php` | Pass, incl. back-dated postings and reversals |
| 5. Rounding never leaks | `packages/ledger/tests/RoundingNeverLeaksTest.php` | Pass, property tests over allocation, tax and FX conversion |
| 6. Posted entries are immutable | `tests/Feature/Invariants/PostedEntriesImmutableTest.php` | Pass, over HTTP and raw SQL |
| 7. Closed periods reject postings | `tests/Feature/Invariants/ClosedPeriodsRejectPostingsTest.php` | Pass for every posting path that exists today |
| 8. Tenants are isolated | `tests/Feature/Tenancy/RouteIsolationTest.php` | Pass, journal routes added |
| 9. Import is idempotent | `tests/Feature/Invariants/ImportIsIdempotentTest.php` | **Todo**: needs bank import (phase 5) |

So 8 of 9 pass. Test 9 cannot exist until there is something to import.

## Read these closely

1. **`JournalEntry::assertBalanced`** (`packages/ledger/src/Journal/JournalEntry.php`).
   Base currency must always balance. Transaction currency must balance only when every
   line shares one currency. Mixed-currency entries (FX settlements) rely on the base
   rule alone.

2. **The ±1 minor-unit tolerance on foreign lines** (`JournalLine` constructor). A foreign
   line's base amount may be one minor unit off the rounded conversion. That slack lets
   `JournalEntryBuilder` convert a group of lines as one total and apportion it with
   `Money::allocate`, so €1 + €1 at 1.115 can still balance against €2. The bound is
   provable: an allocated part is within 1.5 units of its exact share, so within 1 of
   the rounded share. Anything further off is rejected.

3. **`Money::allocate`** (largest remainder, done in bcmath so huge ratios cannot
   overflow). The property test checks that the parts sum exactly and that each part is
   within one unit of its exact share.

4. **The triggers** (`database/migrations/2026_12_19_000200_…`). The balance triggers are
   `DEFERRABLE INITIALLY DEFERRED` and check posted entries only. Tests run them
   `IMMEDIATE`, because RefreshDatabase never commits. That is stricter than production,
   and the posting flow (draft → lines → flip to posted) satisfies both.

5. **`BalanceProjector`**: the three-step fold plus roll-forward. Accounts are locked
   `FOR NO KEY UPDATE` in id order, so two postings to one account cannot interleave.
   Breaking the roll-forward fails test 4; that was checked by doing it.

6. **Locking around posting.** The period lookup takes `FOR SHARE`, so closing a period
   waits for in-flight postings. Reverse and post-draft lock the entry row. Entry
   numbers come from a per-tenant upsert held to commit, which makes them gapless and
   serialises postings within a tenant.

## Mutation checks done

Each of these was broken on purpose and the suite went red. The ones marked *added*
first slipped through, and a test was written to catch them:

- `JournalEntry` base-currency balance check removed (*added*: mixed-currency case)
- `JournalEntry` transaction-currency check removed
- `JournalEntryBuilder` converting per line instead of per group
- DB trigger base check removed (*added*: raw mixed-currency case)
- DB trigger single-currency check removed (*added*: raw single-currency case)
- DB immutability guard removed
- Projector roll-forward removed
- Package importing `Illuminate\…` (architecture test)

## Bugs found while building

- **Event discovery would have registered the balance listener twice.** Every posting
  would have been double-counted in the cache. Discovery is now off.
- **Timestamps were stored five hours off.** The local Postgres runs in Asia/Karachi,
  and Laravel writes `timestamptz` without an offset. The connection now pins UTC.
- **`migrate:fresh` keeps functions.** Trigger functions use `create or replace`.

## Not covered yet, by design

- **Concurrency is argued from locking, not tested.** There is no multi-connection test
  that races two postings. Worth adding if the projector changes.
- **Not built in phase 2**, though SRS §7 conventions would apply: `Idempotency-Key` on
  writes and the audit log (FR-8.5). They belong to the phases that introduce payments
  and administration.
- **Trial balance is a query service with no endpoint.** The report endpoints are
  phase 6; phase 3 needs it in the UI.
