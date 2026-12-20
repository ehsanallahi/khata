<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BankAccountController;
use App\Http\Controllers\Api\V1\BankRuleController;
use App\Http\Controllers\Api\V1\BankStatementController;
use App\Http\Controllers\Api\V1\BankStatementLineController;
use App\Http\Controllers\Api\V1\BillController;
use App\Http\Controllers\Api\V1\CreditNoteController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\ExchangeRateController;
use App\Http\Controllers\Api\V1\ExpenseController;
use App\Http\Controllers\Api\V1\FiscalYearController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\JournalEntryController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PeriodController;
use App\Http\Controllers\Api\V1\ReconciliationController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\TaxRateController;
use App\Http\Controllers\Api\V1\TrialBalanceController;
use App\Http\Controllers\Api\V1\VendorController;
use Illuminate\Support\Facades\Route;

/*
| All routes here are prefixed /api/v1 (bootstrap/app.php).
|
| Route groups:
|   guest        — login only, rate limited
|   auth         — authenticated, no tenant required (session, tenant switch)
|   auth+tenant  — everything tenant-owned. New resource routes go here, and
|                  tests/Feature/Tenancy/RouteIsolationTest.php fails until each
|                  one has a cross-tenant case. Writes here honour the
|                  Idempotency-Key header (§7).
*/

Route::post('auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('auth.login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/tenant', [AuthController::class, 'switchTenant'])->name('auth.tenant');
    // Throttled: the current password is checked here, so it could be guessed.
    Route::post('auth/password', [AuthController::class, 'changePassword'])
        ->middleware('throttle:6,1')
        ->name('auth.password');

    Route::middleware(['tenant', 'idempotent'])->group(function (): void {
        Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
        Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
        Route::patch('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
        Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');
        Route::get('accounts/{account}/ledger', [AccountController::class, 'ledger'])->name('accounts.ledger');

        Route::get('journal-entries', [JournalEntryController::class, 'index'])->name('journal-entries.index');
        Route::post('journal-entries', [JournalEntryController::class, 'store'])->name('journal-entries.store');
        Route::get('journal-entries/{journalEntry}', [JournalEntryController::class, 'show'])->name('journal-entries.show');
        Route::patch('journal-entries/{journalEntry}', [JournalEntryController::class, 'update'])->name('journal-entries.update');
        Route::delete('journal-entries/{journalEntry}', [JournalEntryController::class, 'destroy'])->name('journal-entries.destroy');
        Route::post('journal-entries/{journalEntry}/post', [JournalEntryController::class, 'post'])->name('journal-entries.post');
        Route::post('journal-entries/{journalEntry}/reverse', [JournalEntryController::class, 'reverse'])->name('journal-entries.reverse');

        Route::get('periods', [PeriodController::class, 'index'])->name('periods.index');
        Route::post('periods/{period}/close', [PeriodController::class, 'close'])->name('periods.close');
        Route::post('periods/{period}/reopen', [PeriodController::class, 'reopen'])->name('periods.reopen');
        Route::post('periods/{period}/lock', [PeriodController::class, 'lock'])->name('periods.lock');
        Route::post('periods/{period}/revalue', [PeriodController::class, 'revalue'])->name('periods.revalue');
        Route::post('fiscal-years/{fiscalYear}/close', [FiscalYearController::class, 'close'])->name('fiscal-years.close');

        // ── Sales, purchases and payments (FR-3 to FR-5) ──────────────────
        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::patch('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

        Route::get('vendors', [VendorController::class, 'index'])->name('vendors.index');
        Route::post('vendors', [VendorController::class, 'store'])->name('vendors.store');
        Route::get('vendors/{vendor}', [VendorController::class, 'show'])->name('vendors.show');
        Route::patch('vendors/{vendor}', [VendorController::class, 'update'])->name('vendors.update');
        Route::delete('vendors/{vendor}', [VendorController::class, 'destroy'])->name('vendors.destroy');

        Route::get('tax-rates', [TaxRateController::class, 'index'])->name('tax-rates.index');
        Route::post('tax-rates', [TaxRateController::class, 'store'])->name('tax-rates.store');
        Route::patch('tax-rates/{taxRate}', [TaxRateController::class, 'update'])->name('tax-rates.update');

        Route::get('bank-accounts', [BankAccountController::class, 'index'])->name('bank-accounts.index');
        Route::post('bank-accounts', [BankAccountController::class, 'store'])->name('bank-accounts.store');
        Route::patch('bank-accounts/{bankAccount}', [BankAccountController::class, 'update'])->name('bank-accounts.update');

        Route::get('exchange-rates', [ExchangeRateController::class, 'index'])->name('exchange-rates.index');
        Route::post('exchange-rates', [ExchangeRateController::class, 'store'])->name('exchange-rates.store');

        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::patch('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
        Route::delete('invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
        Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
        Route::post('invoices/{invoice}/send', [InvoiceController::class, 'send'])->name('invoices.send');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::get('invoices/{invoice}/pdf/download', [InvoiceController::class, 'downloadPdf'])
            ->middleware('signed')->name('invoices.pdf.download');

        Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
        Route::post('credit-notes', [CreditNoteController::class, 'store'])->name('credit-notes.store');
        Route::get('credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->name('credit-notes.show');
        Route::patch('credit-notes/{creditNote}', [CreditNoteController::class, 'update'])->name('credit-notes.update');
        Route::delete('credit-notes/{creditNote}', [CreditNoteController::class, 'destroy'])->name('credit-notes.destroy');
        Route::post('credit-notes/{creditNote}/issue', [CreditNoteController::class, 'issue'])->name('credit-notes.issue');
        Route::post('credit-notes/{creditNote}/void', [CreditNoteController::class, 'void'])->name('credit-notes.void');
        Route::post('credit-notes/{creditNote}/allocate', [CreditNoteController::class, 'allocate'])->name('credit-notes.allocate');

        Route::get('bills', [BillController::class, 'index'])->name('bills.index');
        Route::post('bills', [BillController::class, 'store'])->name('bills.store');
        Route::get('bills/{bill}', [BillController::class, 'show'])->name('bills.show');
        Route::patch('bills/{bill}', [BillController::class, 'update'])->name('bills.update');
        Route::delete('bills/{bill}', [BillController::class, 'destroy'])->name('bills.destroy');
        Route::post('bills/{bill}/approve', [BillController::class, 'approve'])->name('bills.approve');
        Route::post('bills/{bill}/void', [BillController::class, 'void'])->name('bills.void');
        Route::post('bills/{bill}/attachments', [AttachmentController::class, 'storeForBill'])->name('bills.attachments.store');

        Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show');
        Route::post('expenses/{expense}/void', [ExpenseController::class, 'void'])->name('expenses.void');
        Route::post('expenses/{expense}/attachments', [AttachmentController::class, 'storeForExpense'])->name('expenses.attachments.store');

        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
        Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download'])
            ->middleware('signed')->name('attachments.download');

        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('payments', [PaymentController::class, 'store'])->name('payments.store');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        Route::post('payments/{payment}/allocate', [PaymentController::class, 'allocate'])->name('payments.allocate');
        Route::post('payments/{payment}/reverse', [PaymentController::class, 'reverse'])->name('payments.reverse');

        // ── Banking and reconciliation (FR-6) ─────────────────────────────
        Route::get('bank-accounts/{bankAccount}/statements', [BankStatementController::class, 'index'])->name('bank-statements.index');
        Route::post('bank-accounts/{bankAccount}/statements/preview', [BankStatementController::class, 'preview'])->name('bank-statements.preview');
        Route::post('bank-accounts/{bankAccount}/statements', [BankStatementController::class, 'store'])->name('bank-statements.store');
        Route::delete('bank-statements/{bankStatement}', [BankStatementController::class, 'destroy'])->name('bank-statements.destroy');

        Route::get('bank-accounts/{bankAccount}/reconciliation', [ReconciliationController::class, 'workspace'])->name('reconciliations.workspace');
        Route::get('bank-accounts/{bankAccount}/reconciliations', [ReconciliationController::class, 'index'])->name('reconciliations.index');
        Route::post('bank-accounts/{bankAccount}/reconciliations', [ReconciliationController::class, 'store'])->name('reconciliations.store');
        Route::get('reconciliations/{reconciliation}', [ReconciliationController::class, 'show'])->name('reconciliations.show');
        Route::patch('reconciliations/{reconciliation}', [ReconciliationController::class, 'update'])->name('reconciliations.update');
        Route::delete('reconciliations/{reconciliation}', [ReconciliationController::class, 'destroy'])->name('reconciliations.destroy');
        Route::post('reconciliations/{reconciliation}/finalise', [ReconciliationController::class, 'finalise'])->name('reconciliations.finalise');
        Route::post('reconciliations/{reconciliation}/unlock', [ReconciliationController::class, 'unlock'])->name('reconciliations.unlock');

        Route::get('bank-statement-lines/{bankStatementLine}/suggestions', [BankStatementLineController::class, 'suggestions'])->name('bank-statement-lines.suggestions');
        Route::post('bank-statement-lines/{bankStatementLine}/match', [BankStatementLineController::class, 'match'])->name('bank-statement-lines.match');
        Route::post('bank-statement-lines/{bankStatementLine}/unmatch', [BankStatementLineController::class, 'unmatch'])->name('bank-statement-lines.unmatch');
        Route::post('bank-statement-lines/{bankStatementLine}/create-entry', [BankStatementLineController::class, 'createEntry'])->name('bank-statement-lines.create-entry');
        Route::post('bank-statement-lines/{bankStatementLine}/exclude', [BankStatementLineController::class, 'exclude'])->name('bank-statement-lines.exclude');
        Route::post('bank-statement-lines/{bankStatementLine}/include', [BankStatementLineController::class, 'include'])->name('bank-statement-lines.include');

        Route::get('bank-rules', [BankRuleController::class, 'index'])->name('bank-rules.index');
        Route::post('bank-rules', [BankRuleController::class, 'store'])->name('bank-rules.store');
        Route::patch('bank-rules/{bankRule}', [BankRuleController::class, 'update'])->name('bank-rules.update');
        Route::delete('bank-rules/{bankRule}', [BankRuleController::class, 'destroy'])->name('bank-rules.destroy');

        Route::get('reports/trial-balance', TrialBalanceController::class)->name('reports.trial-balance');
        Route::get('reports/profit-loss', [ReportController::class, 'profitLoss'])->name('reports.profit-loss');
        Route::get('reports/balance-sheet', [ReportController::class, 'balanceSheet'])->name('reports.balance-sheet');
        Route::get('reports/general-ledger', [ReportController::class, 'generalLedger'])->name('reports.general-ledger');
        Route::get('reports/aged-receivables', [ReportController::class, 'agedReceivables'])->name('reports.aged-receivables');
        Route::get('reports/aged-payables', [ReportController::class, 'agedPayables'])->name('reports.aged-payables');
        Route::get('reports/tax-summary', [ReportController::class, 'taxSummary'])->name('reports.tax-summary');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });
});
