# Phase 7 review guide: currency, demo data and release

Gate (SRS §10): *clone to reconciled statement in five minutes.* From a
fresh clone, `composer setup` and `php artisan db:seed` (about 35 seconds)
give a tenant whose reconciliation screen has a statement waiting to be
matched. The seeded data is covered by `tests/Feature/Invariants/DemoSeederTest.php`.

## Read these carefully

These are the parts of phase 7 that touch the ledger. A green suite does not
settle them.

1. **Cross-currency payments (FR-5.3)**: `app/Actions/Payments/RecordPayment.php`.
   A payment keeps its amount in the party's currency (what it settles). When
   the bank account's currency differs, the caller also gives `bank_amount`,
   what moved through the bank. The entry then has up to three lines:
   - the bank side, in the bank's currency at its rate;
   - the control side, in the party's currency at that day's rate;
   - a base-currency line to realised FX for the conversion difference.

   Each side is alone in its builder group, so its base amount is exactly its
   own rounded conversion and the difference balances to the minor unit. The
   payment's `base_amount_minor` is the control side's base. The allocator is
   unchanged, so it still realises payment-date rate against document rate.
   Total FX always comes out as *bank base − document base*
   (`tests/Feature/Payments/CrossCurrencyPaymentTest.php` checks
   EUR→USD, USD→EUR bills, EUR→GBP and reversal).

   **Rejected alternative:** an implied rate (bank base ÷ party amount) on a
   two-line entry. The ledger keeps 8-decimal rates and allows ±1 minor unit
   of slack, so that breaks above about €1,000,000 per payment.
2. **Year-end close (FR-8.2)**: `app/Actions/Periods/CloseFiscalYear.php`.
   - It locks every period row of the year before summing. Postings take a
     share lock on their period, so nothing can land in the year between the
     sum and the close.
   - It posts one entry on the last day, tagged `year_end_close`, that zeroes
     each income and expense account into retained earnings. Then it closes
     every open period and opens the next year.
   - The Profit and Loss excludes that source type, so a closed year keeps its
     result. The Balance Sheet and Trial Balance include it.
   - A closed year is permanent. Two triggers refuse reopening it or any of its
     periods, even from raw SQL.
   - If the last period is closed or locked, the closing entry is refused with
     the ordinary `period_not_open`.
   - A year can be closed only after its last day is over in the tenant's
     timezone (`period_not_ended`). Before then, entries can still be dated
     inside it. An earlier open year is reported first (`year_end_not_ready`).
3. **Unrealised revaluation (§3)**: `app/Actions/Periods/RevalueForeignBalances.php`.
   - At a period end, it re-measures what is still open in foreign currency at
     the latest rate on or before that day: invoices, bills, and unapplied
     payments and credit notes.
   - The adjustment goes to the control account against the new system account
     4930 *Unrealised FX gain/loss*. A reversal is posted on the first day of
     the next period, opening the next fiscal year if needed.
   - A period is revalued once, and not before its last day
     (`period_not_ended`). On the last day itself it is allowed, because the
     closing rate is known by the evening.
   - "Open" means allocations dated on or before the period end that are active
     *when the revaluation runs*. Revaluing an old period after later
     reversals uses today's knowledge, which only matters until the next-day
     reversal.

## Limitations: worth deciding, not fixing now

- **Foreign-currency bank accounts are not revalued.** A line on a
  currency-restricted account must be in that currency with a base amount
  matching its rate, so a base-only adjustment cannot be posted there.
  Supporting it needs either a separate "FX adjustment" account alongside each
  foreign bank account, or a ledger change.
- **Expenses still require the bank account's currency** (`party_currency_mismatch`).
  FR-5.3 asks only for payments.
- **Year-end close cannot be undone.** The SRS doesn't say whether it should
  be. Reopening would mean reversing the closing entry into a closed period.
- **P&L drill-through across a year end.** The General Ledger still shows
  the closing entry, so for a range that includes the year end, the drill-through
  lines don't add up to the P&L figure. The entry is labelled "Year-end close".
- **An income or expense account restricted to a foreign currency** would make
  the base-currency closing entry fail. The default chart has none.
- **Rate fetching** uses ECB rates through Frankfurter. It is off unless
  `KHATA_RATES_PROVIDER=frankfurter`, makes no calls in tests, and never
  replaces a recorded rate.
- **Deploy** is a written guide ([DEPLOY.md](DEPLOY.md)) with queue workers
  under systemd. The decision log names Horizon for production, but Horizon
  is not a dependency. Adding it is a separate decision.
- **Test time.** `DemoSeederTest` seeds the full dataset inside the test
  transaction and takes about 2½ minutes, so `composer test` is now about
  5 minutes. It is in the `slow` group.

## Also in this phase

- Audit-event labels for the phase 5 banking events (imported, matched,
  finalised …) were missing from `en.ts`. They are added, along with
  `revalued`.
- The README's stray UTF-16 line was removed, and its Status table brought up
  to date.
- **Dialogs opened in the top-left corner** (an older bug, found by a headless
  browser walkthrough of the demo). `FormDialog` and `ConfirmDialog` now centre
  themselves. Selects in the payment dialog get `min-w-0` so a long account name
  no longer overflows.
- **The default chart has 38 accounts** (it had 37). The count checks in
  `AccountsApiTest`, `AuditLogTest` and `PeriodsAndChartTest` are updated.
- **`composer test` no longer stops after 300 seconds.** The script calls
  `Composer\Config::disableProcessTimeout`.
- **Two tests grow tables from empty inside one transaction, and both now
  plan accordingly.** After earlier tests roll back, autovacuum records the
  journal tables as empty. Plans made on that belief, including the triggers'
  cached plans, scan whole tables as the rows pile up. `DemoSeederTest` took
  813 s in the full suite, against about 150 s alone, and `Reports100kGateTest`
  once hung for over 30 minutes. Both now set `plan_cache_mode =
  force_custom_plan` for their transaction and run `ANALYZE` after each bulk
  load. Only the tests are changed; real postings commit as they go.

### Found by walking through the demo in a browser

All 38 screens were opened as the owner. Then the main flows were driven:
- invoices, credit notes, bills and expenses;
- payments, including EUR into USD;
- a journal entry and its reversal;
- a full reconciliation to $0.00, then finalised;
- report exports and drill-through;
- revaluing and closing November;
- posting into a closed month (refused);
- changing the password;
- the viewer and accountant roles.

These were fixed:

- **Paged lists showed "0–0 of 0tal" and "Page 1 of 1s"** on every screen with
  a pager. `t()` replaced placeholders one after another, so `:to` ate the
  start of `:total`, and `:page` the start of `:pages`. It now reads each
  placeholder whole (`resources/js/i18n/index.test.ts`).
- **The general ledger said "0–0 of 9".** Its endpoint sent no `from` or
  `to`, and the view blanked them. The endpoint now sends both, like every
  other list.
- **A quick click on "Record receipt" did nothing.** Clicked while the dialog
  was still loading the open invoices, the amount was still empty. The dialog
  refused, then the message vanished when the amount filled in. Submitting now
  waits for the dialog to finish loading.
- **The reconciliation panel reused one Idempotency-Key per statement line.**
  A second, different request on the same line (create an entry, then match a
  suggestion) was refused with `idempotency_key_reused`. Keys are now per
  distinct request, through `resources/js/lib/requestKeys.ts`. A retry of the
  same request still reuses its key.
- **The demo's cash account went negative** (−$374), because cash expenses had
  no funding. A quarterly $400 petty-cash top-up from the bank keeps it between
  about $1,200 and $1,700.

Noted, not changed: the P&L PDF is 1.4 MB for one page, probably from
embedded fonts. The dashboard shows only the currency, timezone and role.

## Files

- **Migrations:** `2026_12_23_000100_add_bank_side_to_payments`,
  `…000200_add_year_end_close_to_fiscal_years` (columns and two guard triggers),
  `…000300_add_unrealised_fx_account` (index and account for existing tenants,
  with audit rows).
- **Actions:** `Payments/RecordPayment` (changed),
  `Periods/{CloseFiscalYear,RevalueForeignBalances}`,
  `Periods/TransitionPeriod` (refuses reopening in a closed year),
  `ExchangeRates/FetchExchangeRates`.
- **HTTP:** `POST /fiscal-years/{id}/close` (owner), `POST /periods/{id}/revalue`
  (owner, accountant). Both are in the cross-tenant isolation cases.
  `bank_amount` and `bank_fx_rate` are added on payments.
- **Rates:** `app/ExchangeRates/{RateProvider,FrankfurterProvider,FetchedRate}`,
  `rates:fetch` command, `config/khata.php` `rates`, daily schedule.
- **Reports:** `ProfitAndLoss` excludes `year_end_close`.
- **Seeder:** `database/seeders/Demo/DemoDataset.php`, `DatabaseSeeder`.
- **SPA:** the payment dialog takes a bank amount (and bank rate) for a bank
  account in another currency, and the payment view shows it. The Periods
  screen gains *Close year* (owner) and *Revalue FX*.
- **Tests:** `Payments/CrossCurrencyPaymentTest`, `Periods/{YearEndCloseTest,RevaluationTest}`,
  `ExchangeRates/FetchExchangeRatesTest`, `Invariants/DemoSeederTest`. New
  posting paths are added to `ClosedPeriodsRejectPostingsTest` (year-end close
  is tested in `YearEndCloseTest`, because it posts only on 31 December).
- **Docs:** `README.md`, `docs/DEPLOY.md`, `.env.example`.
