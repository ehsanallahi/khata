<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use App\Actions\Accounts\SeedDefaultChart;
use App\Actions\Banking\SaveBankRule;
use App\Actions\Banking\StartReconciliation;
use App\Actions\Journal\CreateDraftEntry;
use App\Actions\Periods\OpenFiscalYear;
use App\Actions\Purchases\RecordExpense;
use App\Actions\Sales\SaveCreditNoteDraft;
use App\Actions\Sales\SaveInvoiceDraft;
use App\Ledger\EntryInput;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\FiscalYear;
use App\Models\Period;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use RaviStack\Ledger\Money\Currency;
use Tests\Support\Banking\BankingFixtures;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

/**
 * One entry per tenant-scoped API route that addresses a record by id
 * (SRS §9 invariant test 8).
 *
 * Each entry creates a record belonging to $other and returns the request
 * that tries to reach it. RouteIsolationTest asserts a user of another tenant
 * gets 404 or 403, and fails if a tenant-scoped route has no entry here, so a
 * new route cannot ship without a cross-tenant test.
 */
final class IsolationCases
{
    /**
     * @return array<string, Closure(Tenant): array{0: string, 1: string, 2?: array<string, mixed>}>
     */
    public static function all(): array
    {
        return [
            // Test-only route registered by RouteIsolationTest; exercises the
            // full chain: session → ResolveTenant → route model binding → scope.
            'testing.probes.show' => fn (Tenant $other): array => [
                'GET',
                '/api/v1/_testing/probes/'.self::probeIn($other),
            ],

            'accounts.update' => fn (Tenant $other): array => [
                'PATCH', '/api/v1/accounts/'.self::accountIn($other), ['name' => 'hijacked'],
            ],
            'accounts.destroy' => fn (Tenant $other): array => [
                'DELETE', '/api/v1/accounts/'.self::accountIn($other),
            ],
            'accounts.ledger' => fn (Tenant $other): array => [
                'GET', '/api/v1/accounts/'.self::accountIn($other).'/ledger',
            ],

            'periods.close' => fn (Tenant $other): array => [
                'POST', '/api/v1/periods/'.self::periodIn($other).'/close',
            ],
            'periods.reopen' => fn (Tenant $other): array => [
                'POST', '/api/v1/periods/'.self::periodIn($other).'/reopen',
            ],
            'periods.lock' => fn (Tenant $other): array => [
                'POST', '/api/v1/periods/'.self::periodIn($other).'/lock',
            ],
            'periods.revalue' => fn (Tenant $other): array => [
                'POST', '/api/v1/periods/'.self::periodIn($other).'/revalue',
            ],
            'fiscal-years.close' => fn (Tenant $other): array => [
                'POST', '/api/v1/fiscal-years/'.self::ledgerTenant($other, fn (): int => FiscalYear::query()->orderBy('starts_on')->valueOrFail('id')).'/close',
            ],

            'journal-entries.show' => fn (Tenant $other): array => [
                'GET', '/api/v1/journal-entries/'.self::draftIn($other),
            ],
            'journal-entries.update' => fn (Tenant $other): array => [
                'PATCH', '/api/v1/journal-entries/'.self::draftIn($other), ['description' => 'hijacked'],
            ],
            'journal-entries.destroy' => fn (Tenant $other): array => [
                'DELETE', '/api/v1/journal-entries/'.self::draftIn($other),
            ],
            'journal-entries.post' => fn (Tenant $other): array => [
                'POST', '/api/v1/journal-entries/'.self::draftIn($other).'/post',
            ],
            'journal-entries.reverse' => fn (Tenant $other): array => [
                'POST', '/api/v1/journal-entries/'.self::postedIn($other).'/reverse',
            ],

            // ── Sales, purchases and payments ──────────────────────────────
            'customers.show' => fn (Tenant $o): array => ['GET', '/api/v1/customers/'.self::sales($o, fn () => SalesFixtures::customer()->id)],
            'customers.update' => fn (Tenant $o): array => ['PATCH', '/api/v1/customers/'.self::sales($o, fn () => SalesFixtures::customer()->id), ['name' => 'hijacked']],
            'customers.destroy' => fn (Tenant $o): array => ['DELETE', '/api/v1/customers/'.self::sales($o, fn () => SalesFixtures::customer()->id)],
            'vendors.show' => fn (Tenant $o): array => ['GET', '/api/v1/vendors/'.self::sales($o, fn () => SalesFixtures::vendor()->id)],
            'vendors.update' => fn (Tenant $o): array => ['PATCH', '/api/v1/vendors/'.self::sales($o, fn () => SalesFixtures::vendor()->id), ['name' => 'hijacked']],
            'vendors.destroy' => fn (Tenant $o): array => ['DELETE', '/api/v1/vendors/'.self::sales($o, fn () => SalesFixtures::vendor()->id)],
            'tax-rates.update' => fn (Tenant $o): array => ['PATCH', '/api/v1/tax-rates/'.self::sales($o, fn () => SalesFixtures::taxRate()->id), ['name' => 'hijacked']],
            'bank-accounts.update' => fn (Tenant $o): array => ['PATCH', '/api/v1/bank-accounts/'.self::sales($o, fn () => SalesFixtures::bank()->id), ['name' => 'hijacked']],

            'invoices.show' => fn (Tenant $o): array => ['GET', '/api/v1/invoices/'.self::draftInvoiceIn($o)],
            'invoices.update' => fn (Tenant $o): array => ['PATCH', '/api/v1/invoices/'.self::draftInvoiceIn($o), ['notes' => 'hijacked']],
            'invoices.destroy' => fn (Tenant $o): array => ['DELETE', '/api/v1/invoices/'.self::draftInvoiceIn($o)],
            'invoices.issue' => fn (Tenant $o): array => ['POST', '/api/v1/invoices/'.self::draftInvoiceIn($o).'/issue'],
            'invoices.void' => fn (Tenant $o): array => ['POST', '/api/v1/invoices/'.self::issuedInvoiceIn($o).'/void'],
            'invoices.send' => fn (Tenant $o): array => ['POST', '/api/v1/invoices/'.self::issuedInvoiceIn($o).'/send'],
            'invoices.pdf' => fn (Tenant $o): array => ['GET', '/api/v1/invoices/'.self::issuedInvoiceIn($o).'/pdf'],
            // A valid signature for the other tenant's invoice: the session and
            // tenant scope must still refuse it.
            'invoices.pdf.download' => fn (Tenant $o): array => ['GET', URL::temporarySignedRoute(
                'invoices.pdf.download', now()->addMinutes(5), ['invoice' => self::issuedInvoiceIn($o)],
            )],

            'credit-notes.show' => fn (Tenant $o): array => ['GET', '/api/v1/credit-notes/'.self::draftCreditNoteIn($o)],
            'credit-notes.update' => fn (Tenant $o): array => ['PATCH', '/api/v1/credit-notes/'.self::draftCreditNoteIn($o), ['notes' => 'hijacked']],
            'credit-notes.destroy' => fn (Tenant $o): array => ['DELETE', '/api/v1/credit-notes/'.self::draftCreditNoteIn($o)],
            'credit-notes.issue' => fn (Tenant $o): array => ['POST', '/api/v1/credit-notes/'.self::draftCreditNoteIn($o).'/issue'],
            'credit-notes.void' => fn (Tenant $o): array => ['POST', '/api/v1/credit-notes/'.self::draftCreditNoteIn($o).'/void'],
            'credit-notes.allocate' => fn (Tenant $o): array => ['POST', '/api/v1/credit-notes/'.self::draftCreditNoteIn($o).'/allocate', ['invoice_id' => 1, 'amount' => 1]],

            'bills.show' => fn (Tenant $o): array => ['GET', '/api/v1/bills/'.self::billIn($o)],
            'bills.update' => fn (Tenant $o): array => ['PATCH', '/api/v1/bills/'.self::billIn($o), ['notes' => 'hijacked']],
            'bills.destroy' => fn (Tenant $o): array => ['DELETE', '/api/v1/bills/'.self::billIn($o)],
            'bills.approve' => fn (Tenant $o): array => ['POST', '/api/v1/bills/'.self::billIn($o).'/approve'],
            'bills.void' => fn (Tenant $o): array => ['POST', '/api/v1/bills/'.self::billIn($o).'/void'],
            'bills.attachments.store' => fn (Tenant $o): array => ['POST', '/api/v1/bills/'.self::billIn($o).'/attachments'],

            'expenses.show' => fn (Tenant $o): array => ['GET', '/api/v1/expenses/'.self::expenseIn($o)],
            'expenses.void' => fn (Tenant $o): array => ['POST', '/api/v1/expenses/'.self::expenseIn($o).'/void'],
            'expenses.attachments.store' => fn (Tenant $o): array => ['POST', '/api/v1/expenses/'.self::expenseIn($o).'/attachments'],

            'attachments.destroy' => fn (Tenant $o): array => ['DELETE', '/api/v1/attachments/'.self::attachmentIn($o)],
            'attachments.download' => fn (Tenant $o): array => ['GET', URL::temporarySignedRoute(
                'attachments.download', now()->addMinutes(5), ['attachment' => self::attachmentIn($o)],
            )],

            'payments.show' => fn (Tenant $o): array => ['GET', '/api/v1/payments/'.self::paymentIn($o)],
            'payments.allocate' => fn (Tenant $o): array => ['POST', '/api/v1/payments/'.self::paymentIn($o).'/allocate', ['allocations' => [['document_id' => 1, 'amount' => 1]]]],
            'payments.reverse' => fn (Tenant $o): array => ['POST', '/api/v1/payments/'.self::paymentIn($o).'/reverse'],

            // ── Banking and reconciliation ─────────────────────────────────
            'bank-statements.index' => fn (Tenant $o): array => ['GET', '/api/v1/bank-accounts/'.self::sales($o, fn () => SalesFixtures::bank()->id).'/statements'],
            'bank-statements.preview' => fn (Tenant $o): array => ['POST', '/api/v1/bank-accounts/'.self::sales($o, fn () => SalesFixtures::bank()->id).'/statements/preview', ['file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Description,Reference,Amount,Balance\n2026-07-01,X,,10.00,10.00\n")]],
            'bank-statements.store' => fn (Tenant $o): array => ['POST', '/api/v1/bank-accounts/'.self::sales($o, fn () => SalesFixtures::bank()->id).'/statements', ['file' => UploadedFile::fake()->createWithContent('s.csv', "Date,Description,Reference,Amount,Balance\n2026-07-01,X,,10.00,10.00\n"), 'mapping' => BankingFixtures::MAPPING]],
            'bank-statements.destroy' => fn (Tenant $o): array => ['DELETE', '/api/v1/bank-statements/'.self::statementIn($o)],

            'reconciliations.workspace' => fn (Tenant $o): array => ['GET', '/api/v1/bank-accounts/'.self::sales($o, fn () => SalesFixtures::bank()->id).'/reconciliation'],
            'reconciliations.index' => fn (Tenant $o): array => ['GET', '/api/v1/bank-accounts/'.self::sales($o, fn () => SalesFixtures::bank()->id).'/reconciliations'],
            'reconciliations.store' => fn (Tenant $o): array => ['POST', '/api/v1/bank-accounts/'.self::sales($o, fn () => SalesFixtures::bank()->id).'/reconciliations', ['statement_date' => '2026-07-31', 'closing_balance' => 0]],
            'reconciliations.show' => fn (Tenant $o): array => ['GET', '/api/v1/reconciliations/'.self::reconciliationIn($o)],
            'reconciliations.update' => fn (Tenant $o): array => ['PATCH', '/api/v1/reconciliations/'.self::reconciliationIn($o), ['closing_balance' => 100]],
            'reconciliations.destroy' => fn (Tenant $o): array => ['DELETE', '/api/v1/reconciliations/'.self::reconciliationIn($o)],
            'reconciliations.finalise' => fn (Tenant $o): array => ['POST', '/api/v1/reconciliations/'.self::reconciliationIn($o).'/finalise'],
            'reconciliations.unlock' => fn (Tenant $o): array => ['POST', '/api/v1/reconciliations/'.self::reconciliationIn($o).'/unlock'],

            'bank-statement-lines.suggestions' => fn (Tenant $o): array => ['GET', '/api/v1/bank-statement-lines/'.self::statementLineIn($o).'/suggestions'],
            'bank-statement-lines.match' => fn (Tenant $o): array => ['POST', '/api/v1/bank-statement-lines/'.self::statementLineIn($o).'/match', ['journal_line_ids' => [1]]],
            'bank-statement-lines.unmatch' => fn (Tenant $o): array => ['POST', '/api/v1/bank-statement-lines/'.self::statementLineIn($o).'/unmatch'],
            'bank-statement-lines.create-entry' => fn (Tenant $o): array => ['POST', '/api/v1/bank-statement-lines/'.self::statementLineIn($o).'/create-entry', ['account_id' => 1]],
            'bank-statement-lines.exclude' => fn (Tenant $o): array => ['POST', '/api/v1/bank-statement-lines/'.self::statementLineIn($o).'/exclude'],
            'bank-statement-lines.include' => fn (Tenant $o): array => ['POST', '/api/v1/bank-statement-lines/'.self::statementLineIn($o).'/include'],

            'bank-rules.update' => fn (Tenant $o): array => ['PATCH', '/api/v1/bank-rules/'.self::bankRuleIn($o), ['name' => 'hijacked']],
            'bank-rules.destroy' => fn (Tenant $o): array => ['DELETE', '/api/v1/bank-rules/'.self::bankRuleIn($o)],
        ];
    }

    private static function probeIn(Tenant $tenant): int
    {
        return app(TenantContext::class)->runAs(
            $tenant,
            fn (): int => Probe::query()->create(['label' => 'theirs'])->id,
        );
    }

    private static function accountIn(Tenant $tenant): int
    {
        // A leaf with no lines: deletable, so a 2xx would mean a real leak.
        return self::ledgerTenant($tenant, fn (): int => LedgerFixtures::account('5800'));
    }

    private static function periodIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => Period::query()->orderBy('starts_on')->valueOrFail('id'));
    }

    private static function draftIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, function (): int {
            $payload = LedgerFixtures::payload();

            return app(CreateDraftEntry::class)->execute(
                EntryInput::toEntry($payload, new Currency('USD')),
            )->id;
        });
    }

    private static function postedIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => LedgerFixtures::post()->id);
    }

    /**
     * @param  Closure(): int  $callback
     */
    private static function sales(Tenant $tenant, Closure $callback): int
    {
        return self::ledgerTenant($tenant, $callback);
    }

    private static function draftInvoiceIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => app(SaveInvoiceDraft::class)
            ->execute(null, SalesFixtures::invoicePayload(SalesFixtures::customer()))->id);
    }

    private static function issuedInvoiceIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => SalesFixtures::issuedInvoice(SalesFixtures::customer())->id);
    }

    private static function draftCreditNoteIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, function (): int {
            $payload = SalesFixtures::invoicePayload(SalesFixtures::customer());
            unset($payload['fx_rate']);

            return app(SaveCreditNoteDraft::class)->execute(null, $payload)->id;
        });
    }

    private static function billIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => SalesFixtures::approvedBill(SalesFixtures::vendor())->id);
    }

    private static function expenseIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => app(RecordExpense::class)->execute([
            'bank_account_id' => SalesFixtures::bank()->id,
            'expense_date' => '2026-07-15',
            'lines' => [['description' => 'Taxi', 'quantity' => '1', 'unit_price' => 20_00, 'account_id' => LedgerFixtures::account('5800')]],
        ])->id);
    }

    private static function attachmentIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => Attachment::query()->create([
            'attachable_type' => 'bills',
            'attachable_id' => self::billIn($tenant),
            'disk' => 'local',
            'path' => 'attachments/none.pdf',
            'original_name' => 'receipt.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 100,
        ])->id);
    }

    private static function paymentIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => SalesFixtures::received(SalesFixtures::customer(), 10_00)->id);
    }

    private static function statementIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => BankingFixtures::import(
            SalesFixtures::bank(),
            [['2026-07-01', 'DEPOSIT', '', '10.00', '10.00']],
        )->id);
    }

    private static function statementLineIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => BankingFixtures::line(
            BankingFixtures::import(SalesFixtures::bank(), [['2026-07-01', 'DEPOSIT', '', '10.00', '10.00']]),
        )->id);
    }

    private static function reconciliationIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => app(StartReconciliation::class)->execute(
            SalesFixtures::bank(),
            CarbonImmutable::parse('2026-07-31'),
            0,
        )->id);
    }

    private static function bankRuleIn(Tenant $tenant): int
    {
        return self::ledgerTenant($tenant, fn (): int => app(SaveBankRule::class)->execute(null, [
            'name' => 'Fee rule',
            'match_field' => 'description',
            'match_operator' => 'contains',
            'match_value' => 'fee',
            'target_account_id' => LedgerFixtures::account('5600'),
        ])->id);
    }

    /**
     * Give a bare factory tenant a chart and an open fiscal year, then run
     * $callback as that tenant.
     *
     * @param  Closure(): int  $callback
     */
    private static function ledgerTenant(Tenant $tenant, Closure $callback): int
    {
        return app(TenantContext::class)->runAs($tenant, function () use ($callback): int {
            if (! Account::query()->exists()) {
                app(SeedDefaultChart::class)->execute();
                app(OpenFiscalYear::class)->execute(2026);
            }

            return $callback();
        });
    }
}
