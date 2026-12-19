# Phase 4 review guide: sales and purchases

Gate (SRS §10): *an invoice issued, part-paid and credited still balances.*
`tests/Feature/Sales/GateTest.php` runs it through HTTP:
1. Issue an invoice with a discount and tax.
2. Record a part payment.
3. Issue a credit note applied to the invoice.
4. Pay the rest.

After every step the test checks that the trial balance nets to zero and that the
receivable control account equals what is still open on the invoice. At the end
it runs `ledger:balances`.

`tests/Feature/Sales/InvoiceLifecycleTest.php` covers the same ground at the
action level. It adds payment reversal, overpayment credit, void, gapless
numbering, and foreign currency.

The backend (plan steps 1–7) was reviewed first, as agreed. The SPA screens
followed; see [SPA](#spa) and [Backend changes made for the SPA](#backend-changes-made-for-the-spa).

## Read these closely

1. **Realised FX on allocation** (`app/Documents/Allocator.php`, `baseShare` and
   `postDifference`). An invoice is debited to the receivable at its own rate, and a
   payment is credited at its own rate. Each allocation records both base values:
   `target_base_minor` and `source_base_minor`. When they differ, a separate entry
   clears the difference to FX gain/loss (subtype `fx_gain_loss`), linked from
   `allocations.fx_entry_id`.
   - The subtle part is rounding across part payments. An allocation that settles
     the *rest* of a document does not convert. It takes whatever base is left on
     that document (its base total minus the base of earlier active allocations).
     So a fully settled invoice leaves exactly zero base on the control account,
     whatever rounding happened along the way. The lifecycle test pays a EUR
     invoice in two parts at a different rate each time and asserts the exact net
     loss.
   - On the payable side the signs flip. The comment in `postDifference` derives
     the direction.
   - Reversing an allocation reverses its FX entry, if it has one, through
     `ReverseJournalEntry`.

2. **Database backstops** (migration `2026_12_21_000200`, tested in
   `tests/Feature/Invariants/PostedDocumentsImmutableTest.php` with raw SQL).
   - `document_guard` makes a posted document immutable except for a named list of
     columns: status, voided_at, void_entry_id, plus sent_at on invoices.
     - A posted document cannot go back to draft.
     - Void and reversed are terminal.
     - Only drafts can be deleted.
   - `document_lines_guard` rejects inserting, updating or deleting lines on any
     document that is not a draft.
   - `allocation_check` is a **deferred** constraint trigger. At commit it locks
     both documents and checks:
     - both are posted;
     - same party, currency and control account;
     - active allocations do not exceed either document's total.

     The over-allocation test inserts a row by hand and forces the check with
     `set constraints all immediate`.
   - `allocations` is append-only. The only change allowed is marking a row
     reversed, once.
   - `exchange_rates` is append-only.

3. **Lock order.** Every path that touches allocations locks rows in the same
   order: the source (payment or credit note) first, then its targets in ascending
   id. These paths are `RecordPayment`, `AllocatePayment`, `ReversePayment`,
   `IssueCreditNote`, `AllocateCreditNote`, and `VoidDocument` for credit notes.
   The deferred trigger then re-locks rows the transaction already holds. As in
   Phase 3, this is argued from the code, not tested: there is no multi-connection
   test.

4. **Document posting** (`app/Documents/DocumentPoster.php`).
   - The control line is added to the builder first. So its base amount is the
     exact sum of the document's base amounts, and `base_total_minor` is read
     straight from it.
   - Tax is calculated once per rate on the discounted total, then split across
     lines with `Money::allocate` (`Calculator`).
   - The document number comes from `DocumentSequences` inside the posting
     transaction. A failed post rolls the number back, so there are no gaps.

## SPA

Each feature folder has its own routes, store, types and API module.

- **`features/documents/`** is shared by sales and purchases and has no routes.
  It holds the line grid, totals panel, preview, status badge, the allocations
  and attachments panels, the party dialog, the filters bar, `useDraftForm`
  (dirty guard, Ctrl+S, idempotency keys renewed when the form changes) and
  `useLineEditor`.
- **`features/sales/`**: invoices, credit notes and customers, each with a
  list, an editor and a detail view.
- **`features/purchases/`**: bills, expenses and vendors.
- **`features/payments/`**: the payments list, a payment's detail view
  (apply its unapplied remainder, reverse it) and `PaymentDialog`, which is
  also opened from invoices, bills, customers and vendors.
- **`features/settings/`**: gains tax rates, bank accounts and exchange rates.
- **Navigation** is grouped into Sales, Purchases, Banking, Accounting and
  Settings.

What to look at:

- **`documents/calculator.ts` is a port of `App\Documents\Calculator`.** The
  editor and preview show totals as the server will compute them: rounding
  half up, the discount split by largest remainder, and tax once per rate.
  `calculator.cases.json` holds 200 generated cases, and both
  `CalculatorTest.php` and `calculator.test.ts` assert against it, so a change
  on either side breaks a test. The server still recomputes on save; the
  client figure is only a display.
- **The preview is not the PDF.** `DocumentPreview.vue` mirrors the layout of
  `pdf/invoice.blade.php` but is a separate template. A change to one needs the
  same change in the other.
- **Applying a payment.**
  - `payments/allocation.ts` fills open documents oldest-first and checks each
    row against the document's open amount and the payment's total.
  - The payment amount follows the applied total until the user types an
    amount.
  - Any remainder is held as unapplied credit.
  - All of this is a convenience; the server re-checks under lock.
- **Writes wait for the server.** Saving, issuing, voiding, allocating and
  reversing all await the response and then reload. Nothing is updated
  optimistically.
- **Party pickers load at most 200 active parties** (`per_page` limit). Above
  that, the picker needs server-side search. That change is not made.
- **PDF and email need a queue worker.** `GET /invoices/{id}/pdf` returns 202
  while the job renders; the view polls and says when it is slow. Locally,
  `QUEUE_CONNECTION=database`, so run `php artisan queue:work`.

## Backend changes made for the SPA

Each one has a test.

- **Derived `status=open` filter.** It selects invoices, bills and credit notes
  whose total is more than what is allocated. The payment dialog uses it to
  list documents a payment can be applied to.
  - `overdue` now applies only to documents that have a due date. On credit
    notes it matches nothing.
- **Bug fix: payments filtered by party.** `party_id` matched both
  `customer_id` and `vendor_id`, so a customer and a vendor with the same id
  saw each other's payments. The filter now needs a `direction` and uses the
  matching column. Without a direction it returns 422.
- **Credit-note filters.** The derived filters (open, partial, paid) were
  inactive on credit notes because their allocation column was not set. It is
  now set.
- **Audit history types.** `ListAuditLogsRequest::TYPES` lists every
  auditable type. Before this change, the history of every Phase 4 record was
  refused. A test asserts the list equals every model's `auditType()`.
- **PDF address order.** The billing address prints in a fixed field order.
  jsonb does not keep key order, so the stored order cannot be relied on.
- **`SaveRecord`** refreshes the model after saving, so database defaults
  reach the response.

## Decisions

- **No stored `amount_paid`.**
  - Open amounts are derived from active allocations (`Settlement`, plus `withSum`
    subqueries in lists).
  - `status` holds lifecycle only: draft, issued/approved/posted, void.
  - The display status (`draft | issued | sent | partial | paid | void`, with
    `approved` in place of `issued` for bills) and the `is_overdue` flag are
    derived. The status filters in `DocumentSearch` use correlated subqueries
    rather than reading a column.
- **One `allocations` table** for payment→invoice, payment→bill and
  credit note→invoice. A check constraint requires exactly one source and one
  target.
- **Uniform lines.** Every document line carries an `account_id`: the revenue
  account on invoices, the expense account on bills. The tax rate is copied onto
  the line, so later changes to a rate don't rewrite history.
- **Payments use `customer_id` / `vendor_id`**, not a polymorphic party, so the
  composite tenant foreign keys still apply.
- **`bank_accounts` exists now.** Payments and expenses need it. `SeedDefaultChart`
  creates one for each cash and bank account. Phase 5 (reconciliation) builds on it.
- **Foreign currency** works for documents and payments: realised FX is posted on
  allocation. Phase 7 still owns revaluation, rate fetching and the demo FX
  customer.
- **PDF rendering is lazy.** `GET /invoices/{id}/pdf` returns 200 with a signed URL
  if the file is current, or 202 and queues `RenderInvoicePdf`. The stored path
  includes `updated_at`, so a voided invoice gets a new file.
- **Attachments are served only through signed, expiring routes.** The local disk
  is set to `serve => false`. File names on disk are random, and uploads are
  checked by content: images and PDF, 10 MB maximum.

## Limitations: worth deciding, not fixing now

- **Cross-currency payments (FR-5.3) are not supported.** A payment's currency must
  match both the party's and the bank account's, and so must an expense's. A EUR
  customer paying into a USD account is refused with `party_currency_mismatch`.
  Supporting it needs a third rate on the payment, and a clear statement of which
  side the FX lands on.
- No compound tax. Each line has at most one rate.
- No vendor credits, refunds of customer credit, or write-offs.
- Numbering prefixes can be set only through `tenants.settings.numbering`. There is
  no endpoint yet.
- Invoice email goes through the queue (`SendInvoiceEmail`). Locally, the queue is
  the database driver, so mail is only sent while a worker runs.
- Party pickers load at most 200 active parties. Above that, the picker needs
  server-side search.

## Checks

All pass: `composer test` (418 tests, 1 skipped), `composer lint`, `composer analyse`,
`npm run lint`, `npm run typecheck`, `npm run test` (104 tests), `npm run build`.

New posting paths in `ClosedPeriodsRejectPostingsTest`:
- issue invoice
- void invoice
- issue credit note
- approve bill
- record expense
- record payment
- reverse payment
- FX allocation

`IsolationCases` gained 36 route cases.
