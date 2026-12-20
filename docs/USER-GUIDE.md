# Khata user guide: a walkthrough of the demo

This guide walks through Khata screen by screen, using the demo company the
seeder builds. To install the app, see the [README](../README.md).

## 0. Start the app

```
pg_ctl -D C:\Users\ADMIN\devtools\pgdata -l C:\Users\ADMIN\devtools\pgdata\server.log start
php artisan migrate:fresh --seed     # resets the dev database and loads the demo (~35 s)
php artisan serve                    # terminal 1
npm run dev                          # terminal 2
```

`migrate:fresh` deletes everything in the dev database. Leave it out if you
only want to add the demo to an existing database (`php artisan db:seed`).

Open http://127.0.0.1:8000 and sign in:

| Email | Role | Can |
| --- | --- | --- |
| owner@khata.test | Owner | everything, including closing a fiscal year |
| accountant@khata.test | Accountant | everything except owner-only settings and year-end close |
| viewer@khata.test | Viewer | look, not change |

The password for all three is `password`.

The demo company is **Demo Trading Co**. Its base currency is USD, its fiscal
year starts in July, and its timezone is Asia/Karachi. It holds twelve months
of history ending on the day you seeded.

## 1. Dashboard

The landing page. It shows the company's base currency, its timezone and your
role. Everything else is in the menu on the left.

## 2. Chart of accounts

**Accounting → Chart of accounts**

- 38 accounts arranged as a tree under assets, liabilities, equity, income and
  expenses. Header accounts group the others and don't accept postings.
- System accounts, such as receivables, payables, *FX gain/loss* and
  *4930 Unrealised FX gain/loss*, are used by the app's own postings. You
  can't delete them.
- Click an account to open its **ledger**: every line posted to it, with a
  running balance.

No balance is typed in or stored by hand. Every figure in Khata is worked out
from journal entries.

## 3. Sales

### Customers

**Sales → Customers.** There are 40 customers. **Berlin Optik GmbH** is
invoiced in EUR; the rest are in USD. Open a customer to see their invoices,
payments, what they still owe, and a **History** of changes to the record.

### Invoices

**Sales → Invoices.** The 300 invoices cover drafts, issued invoices (paid,
part-paid and overdue) and voids.

To make one:

1. Choose **New invoice**, pick a customer and add lines. The 8% sales tax is
   applied to taxable lines.
2. Save. The invoice is a **draft**: you can still edit or delete it, and it
   isn't in the books yet.
3. Choose **Issue**. This posts the invoice to the ledger: receivables are
   debited, and income and sales tax are credited.

An issued invoice can't be edited. To cancel it, choose **Void**. Khata
posts a reversing entry, and the invoice stays on record marked *Void*. If
payments or credits are applied to it, reverse those first.

### Credit notes

**Sales → Credit notes.** Issue a credit note for a customer, then apply it to
one of their open invoices to reduce what they owe.

## 4. Payments

Record a payment from an invoice or bill with **Record payment**, or from
**Payments** with **Receive payment** or **Pay a vendor**.

1. Choose the customer or vendor, the bank account and the amount.
2. Under **Apply to invoices** (or bills), choose which documents the payment
   settles. **Apply oldest first** fills them in date order. Anything not applied
   is kept as **Unapplied** credit, to apply later.
3. Choose **Record receipt** or **Record payment**.

### Payments in another currency

Try one: receive a payment from **Berlin Optik GmbH** for €100 into the USD
bank account.

- The dialog asks for the **Bank amount**: the USD that actually reached the
  bank, for example $109.50.
- The payment settles €100 of invoices, and the bank shows $109.50.
- Exchange differences go to the *FX gain/loss* account. That covers the gap
  between the invoice's rate and the payment-day rate, and the gap between
  that rate and what the bank paid.
- The payment page shows both amounts.

A payment can't be edited once recorded. Reversing it reopens the documents it
settled.

## 5. Purchases

This works like Sales, for money going out.

- **Vendors.** 16 suppliers.
- **Bills.** 200 bills. A bill is posted to the ledger when you choose
  **Approve**. Pay it with **Record payment**, or cancel it with **Void**.
- **Expenses.** One-off spending paid straight from a bank account, with no
  bill. An expense must be in the bank account's currency.

## 6. Journal

**Accounting → Journal** lists every posted entry, whatever created it:
invoices, payments, bank matches, revaluations, year-end close, and manual
entries.

- **New entry** makes a manual journal. Debits must equal credits, or the
  entry can't be posted.
- A posted entry can't be edited or deleted. To correct one, choose
  **Reverse**. Khata posts the opposite entry and links the two, marked
  *Reverses* and *Reversed by*. Then post the correct entry.

## 7. Banking: reconciling a bank statement

**Banking → Reconciliation** compares the bank's statement with the books.

1. Choose the bank account.
2. **Reconciliation history** shows the month before last, already
   reconciled and finalised.
3. Last month's statement is imported, with nothing matched yet. If no
   reconciliation is in progress, choose **Start reconciliation**.
4. Work through the statement lines:
   - **Suggested matches** pair a statement line with a payment already in
     the books. Choose **Match** to accept one.
   - The **bank fee** line is picked up by a bank rule. Accept the entry it
     proposes.
   - One deposit isn't in the books at all. Choose **Create entry** to post it
     straight from the statement line.
   - **Match with split** handles a line that covers more than one entry.
     **Exclude** handles a line that should be ignored.
5. One receipt in the books isn't on this statement yet. It stays uncleared
   and is carried forward to the next statement.
6. When **Difference** reaches 0.00, choose **Finalise**. This locks the
   matched lines up to the statement date.

To load a new statement, use **Import CSV**. You tell Khata which column
holds the date, the description and the amount, and it shows a preview before
importing.

**Banking → Bank rules** holds rules that categorise lines automatically,
such as bank fees and interest.

## 8. Reports

All reports are under **Reports**.

- **Trial balance.** Every account's balance. Total debits equal total
  credits exactly.
- **Profit & loss** and **Balance sheet.** Use **Compare** to show the
  previous period or the prior year alongside. The balance sheet shows
  retained earnings from the fiscal year that has been closed.
- **General ledger.** The lines behind any account. Click a figure in a report
  to see the lines behind it here.
- **Aged receivables** and **Aged payables.** What is owed, grouped by how
  overdue it is: current, 1–30, 31–60, 61–90 and over 90 days.
- **Tax summary.** Sales tax collected and paid.

Reports can be downloaded with **Export CSV** or **Export PDF**.

## 9. Settings

### Periods

**Settings → Periods** lists each month, grouped by fiscal year.

- **Close** a month once its books are done. Nothing can be posted into a
  closed month. An owner can **Reopen** it, or **Lock** it, which is
  permanent.
- **Revalue FX** re-measures what is still open in foreign currency (EUR
  invoices, bills and unapplied payments) at the month-end rate. The
  difference goes to *Unrealised FX gain/loss* and is reversed on the first
  day of the next month. Each month can be revalued once, from its last day
  onward.
- **Close year** (owner only, after the year has ended) moves the year's
  income and expenses into retained earnings, closes its months and opens the
  next year. **This can't be undone.**

### Tax rates, bank accounts, exchange rates

- **Tax rates.** Add or change sales tax rates.
- **Bank accounts.** Each bank account, its currency, and its opening
  balance for reconciliation.
- **Exchange rates.** Rates are entered by hand by default. To fetch European
  Central Bank rates daily, set `KHATA_RATES_PROVIDER=frankfurter` in `.env`.
  A fetched rate never replaces one you entered.

## 10. Your password

Click your name at the top right to open **Change password**. Enter your
current password, then the new one twice. It must be at least 12 characters.
Changing it signs you out on every other browser and device; the one you're
using stays signed in.

## 11. History and roles

- Each record (invoice, bill, payment, journal entry, customer, vendor) has a
  **History** panel. It shows who created, changed, posted, reversed, closed
  or locked the record, when, and which fields changed. History can't be
  edited or deleted.
- Sign in as **accountant@khata.test** to try the accountant role, or as
  **viewer@khata.test** to see the app read-only.

## What Khata won't let you do, and why

| You try to | Khata | Because |
| --- | --- | --- |
| Edit or delete a posted entry, invoice or payment | refuses | posted records are permanent; correct them with a reversal or void |
| Post into a closed or locked month | refuses | closed months are final |
| Post an entry whose debits and credits differ | refuses | every entry must balance |
| Reopen a month in a closed fiscal year | refuses | year-end close is permanent |
| Revalue a month that hasn't ended, or revalue it twice | refuses | the month-end rate isn't known yet, or it's already done |
| Close a year before it has ended, or before the year before it | refuses | entries can still be dated in it, and years close in order |
