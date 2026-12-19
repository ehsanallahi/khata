# Phase 5 review guide: banking and reconciliation

Gate (SRS §10): *a statement reconciles to zero difference end to end.*
`tests/Feature/Banking/ReconciliationGateTest.php` runs it through HTTP:
1. Preview a CSV statement with auto-guessed columns, then import it.
2. Create a bank rule for a recurring fee.
3. Load the reconciliation workspace and verify the rule proposal and candidate list.
4. Start a reconciliation, confirm a 1-to-1 suggestion, a many-to-one deposit pair, a vendor payment, a split (receipt less $5 bank charge), exclude a correction pair, and confirm the bank rule's entry.
5. Verify early finalisation is refused (`reconciliation_incomplete`), then finalise at zero difference.
6. Verify `last_reconciled_on`, `ledger:balances`, trial balance netting to zero, idempotent re-import (`skipped_count: 7`), and that a cleared payment can no longer be reversed (`entry_reconciled`).

`tests/Feature/Banking/CsvImportAndRulesTest.php` covers column mapping persistence per bank account, overlapping duplicate skipping, split In/Out columns, empty statement rejection, statement deletion guards, and bank rule priority/scope.

`tests/Feature/Banking/ReconciliationInvariantsTest.php` covers unlocking only the latest finalised reconciliation, rematching after unlock, reversal guards (`entry_matched` / `entry_reconciled`), and raw SQL database trigger backstops.

## Read these closely

1. **Matching algorithm & scoring** (`app/Banking/Matching/MatchRanker.php`, `app/Banking/LedgerLines.php`).
   - Scores candidate journal lines by amount equality, date proximity (`DAYS_BEFORE` / `DAYS_AFTER`), and description similarity, and searches for 2-line combinations for many-to-one deposits.
   - `LedgerLines::eligible()` restricts candidates to posted, unreversed lines on the bank's ledger account, in the bank's currency, on or after `reconcile_from`, with no active `bank_matches`.

2. **Database backstops** (migration `2026_12_22_000200_create_banking_invariant_triggers.php`).
   - `bank_statement_lines_consistent` and `bank_matches_consistent` are `DEFERRABLE INITIALLY DEFERRED` constraint triggers enforcing that every `matched` line's active matches sum exactly to `amount_minor`, and `unmatched`/`excluded` lines have zero active matches.
   - Because `tests/TestCase.php` sets `set constraints all immediate` under `RefreshDatabase`, `MatchStatementLine` and `UnmatchStatementLine` defer those two triggers across their two writes and immediately set them `IMMEDIATE` right after so the database check still runs inside the action's transaction.
   - `bank_matches_guard` keeps `bank_matches` append-only (only `unmatched_at`/`unmatched_by` can be set once, and never inside a finalised reconciliation).
   - `bank_statement_lines_guard` prevents editing imported line amounts/dates/descriptions and freezes lines stamped with a finalised `reconciliation_id`.
   - `reconciliations_finalised_balanced` checks at commit that all lines up to `statement_date` are stamped, the difference is zero, and opening/closing balances chain cleanly.
   - `journal_entries_matched_reversal_guard` blocks reversing any entry with an active bank match.

## SPA

- **Reconciliation workspace** (`resources/js/features/banking/ReconciliationView.vue`, `MatchLinePanel.vue`, `StatementImportDialog.vue`):
  - Bank account and statement selector, CSV import dialog with column-mapping preview and persistence, live summary bar (opening, closing, cleared, difference, ledger balance), two-column statement lines vs unreconciled ledger candidates, ranked suggestions, manual/many-to-one/split matching, rule proposal confirmation, exclude/include, finalise, and unlock.
- **Bank rules** (`resources/js/features/banking/BankRulesView.vue`):
  - CRUD for description/reference matching rules (`contains`, `starts_with`, `ends_with`, `equals`), priority, and target account.
