# Phase 6 review guide: reporting

Gate (SRS §10): *every report reconciles to the journal at 100,000 lines.*
`tests/Feature/Reports/Reports100kGateTest.php` inserts 50,000 balanced 2-line entries (100,000 posted `journal_lines`) and asserts:
- Trial Balance nets to zero (`total_debit === total_credit`).
- Profit & Loss `net_profit` equals Balance Sheet `current_earnings`.
- Balance Sheet `total_assets === total_liabilities_and_equity`.
- Every account in the Trial Balance agrees with its General Ledger closing balance.

`tests/Feature/Reports/ReportsTest.php` covers:
- Profit & Loss and Balance Sheet with comparative periods (`previous`, `prior_year`, `compare_as_of`).
- General Ledger opening/movements/closing.
- Aged Receivables and Aged Payables across `current`, `1_30`, `31_60`, `61_90`, and `over_90` buckets, including unallocated payments/credit notes.
- Tax Summary grouping collected and paid tax by tax rate.
- CSV and PDF (`barryvdh/laravel-dompdf`) exports across all reports.

## Files added / updated

- **Backend queries & PDF:** `app/Reports/{ProfitAndLoss,BalanceSheet,AgedReport,TaxSummary,ReportPdf}.php`, `resources/views/pdf/reports/table.blade.php`.
- **Controllers & routes:** `app/Http/Controllers/Api/V1/ReportController.php`, `app/Http/Requests/Reports/ReportRequest.php`, PDF export added to `TrialBalanceController.php`, routes in `routes/api.php`.
- **SPA:** `resources/js/features/reports/{ProfitLossView,BalanceSheetView,GeneralLedgerView,AgedReportView,TaxSummaryView}.vue`, updated `TrialBalanceView.vue`, `store.ts`, `types.ts`, `routes.ts`, and `AppShell.vue`.
