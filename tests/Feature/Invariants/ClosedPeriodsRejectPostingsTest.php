<?php

declare(strict_types=1);

use App\Actions\Banking\MatchStatementLine;
use App\Actions\Documents\VoidDocument;
use App\Actions\Journal\CreateDraftEntry;
use App\Actions\Journal\PostDraftEntry;
use App\Actions\Journal\PostJournalEntry;
use App\Actions\Journal\ReverseJournalEntry;
use App\Actions\Payments\AllocatePayment;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\ReversePayment;
use App\Actions\Periods\RevalueForeignBalances;
use App\Actions\Periods\TransitionPeriod;
use App\Actions\Purchases\ApproveBill;
use App\Actions\Purchases\RecordExpense;
use App\Actions\Purchases\SaveBillDraft;
use App\Actions\Sales\IssueCreditNote;
use App\Actions\Sales\IssueInvoice;
use App\Actions\Sales\SaveCreditNoteDraft;
use App\Actions\Sales\SaveInvoiceDraft;
use App\Ledger\EntryInput;
use App\Models\JournalEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RaviStack\Ledger\Exceptions\InvalidPeriodTransition;
use RaviStack\Ledger\Exceptions\PeriodNotOpen;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Period\PeriodStatus;
use Tests\Support\Banking\BankingFixtures;
use Tests\Support\Ledger\LedgerFixtures;
use Tests\Support\Sales\SalesFixtures;

/*
| SRS §9 invariant test 7 — closed periods reject postings.
|
| Every posting path is a case in the dataset below, and each is run against
| a closed and a locked period. Later modules (invoice issue, bill approval,
| payments, bank matches) add their posting path here as a new case.
*/

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->tenant = LedgerFixtures::tenant(owner: $this->user);
    LedgerFixtures::actAs($this->tenant);
});

/**
 * Each path attempts a posting dated 2026-03-15 and returns a callable that
 * performs it. Setup that must succeed (e.g. posting an original to reverse)
 * happens before the period is closed.
 *
 * @return array<string, array{Closure(): Closure(): mixed}>
 */
function postingPaths(): array
{
    return [
        'post a new entry (PostJournalEntry, used by every module)' => [fn () => function () {
            return app(PostJournalEntry::class)->execute(
                EntryInput::toEntry(LedgerFixtures::payload(date: '2026-03-15'), new Currency('USD')),
            );
        }],
        'post a draft (POST /journal-entries/{id}/post)' => [function () {
            $draft = app(CreateDraftEntry::class)->execute(
                EntryInput::toEntry(LedgerFixtures::payload(date: '2026-03-15'), new Currency('USD')),
            );

            return fn () => app(PostDraftEntry::class)->execute($draft);
        }],
        'reverse into the period (POST /journal-entries/{id}/reverse)' => [function () {
            $original = LedgerFixtures::post(5_000, '2026-02-10');

            return fn () => app(ReverseJournalEntry::class)->execute($original, new DateTimeImmutable('2026-03-15'));
        }],

        // ── Phase 4: sales, purchases and payments ──────────────────────────
        'issue an invoice (POST /invoices/{id}/issue)' => [function () {
            $draft = app(SaveInvoiceDraft::class)->execute(null, SalesFixtures::invoicePayload(SalesFixtures::customer(), date: '2026-03-15'));

            return fn () => app(IssueInvoice::class)->execute($draft);
        }],
        'void an invoice into the period (POST /invoices/{id}/void)' => [function () {
            $invoice = SalesFixtures::issuedInvoice(SalesFixtures::customer(), date: '2026-02-10');

            return fn () => app(VoidDocument::class)->execute($invoice, CarbonImmutable::parse('2026-03-15'));
        }],
        'issue a credit note (POST /credit-notes/{id}/issue)' => [function () {
            $payload = SalesFixtures::invoicePayload(SalesFixtures::customer(), date: '2026-03-15');
            $draft = app(SaveCreditNoteDraft::class)->execute(null, $payload);

            return fn () => app(IssueCreditNote::class)->execute($draft);
        }],
        'approve a bill (POST /bills/{id}/approve)' => [function () {
            $draft = app(SaveBillDraft::class)->execute(null, [
                'vendor_id' => SalesFixtures::vendor()->id,
                'bill_date' => '2026-03-15',
                'lines' => [['description' => 'Paper', 'quantity' => '1', 'unit_price' => 50_00, 'account_id' => LedgerFixtures::account('5500')]],
            ]);

            return fn () => app(ApproveBill::class)->execute($draft);
        }],
        'record an expense (POST /expenses)' => [fn () => fn () => app(RecordExpense::class)->execute([
            'bank_account_id' => SalesFixtures::bank()->id,
            'expense_date' => '2026-03-15',
            'lines' => [['description' => 'Taxi', 'quantity' => '1', 'unit_price' => 20_00, 'account_id' => LedgerFixtures::account('5800')]],
        ])],
        'record a payment (POST /payments)' => [function () {
            $customer = SalesFixtures::customer();

            return fn () => SalesFixtures::received($customer, 10_00, date: '2026-03-15');
        }],
        'reverse a payment into the period (POST /payments/{id}/reverse)' => [function () {
            $payment = SalesFixtures::received(SalesFixtures::customer(), 10_00, date: '2026-02-10');

            return fn () => app(ReversePayment::class)->execute($payment, CarbonImmutable::parse('2026-03-15'));
        }],
        'allocate across rates, posting realised FX into the period (POST /payments/{id}/allocate)' => [function () {
            $customer = SalesFixtures::customer('EUR');
            $bank = SalesFixtures::foreignBank('EUR');
            $invoice = SalesFixtures::issuedInvoice($customer, [[100_00]], '2026-02-01', fxRate: '1.10');
            $payment = SalesFixtures::received($customer, 100_00, date: '2026-02-05', fxRate: '1.20', bank: $bank);

            return fn () => app(AllocatePayment::class)->execute(
                $payment, [['document_id' => $invoice->id, 'amount' => 100_00]], CarbonImmutable::parse('2026-03-15'),
            );
        }],

        // ── Phase 7: currency, year-end ───────────────────────────────────────
        // Year-end close posts only on the year's last day, so its case lives
        // in tests/Feature/Periods/YearEndCloseTest.php.
        'revalue foreign balances at the period end (POST /periods/{id}/revalue, §3)' => [function () {
            SalesFixtures::issuedInvoice(SalesFixtures::customer('EUR'), [[100_00]], '2026-02-10', fxRate: '1.10');
            SalesFixtures::rate('EUR', '1.20', '2026-03-31');

            return fn () => app(RevalueForeignBalances::class)->execute(LedgerFixtures::period('2026-03-15'));
        }],
        'record a cross-currency payment with a conversion line (POST /payments, FR-5.3)' => [function () {
            $customer = SalesFixtures::customer('EUR');

            return fn () => app(RecordPayment::class)->execute([
                'direction' => 'received',
                'party_id' => $customer->id,
                'payment_date' => '2026-03-15',
                'bank_account_id' => SalesFixtures::bank()->id,
                'amount' => 100_00,
                'fx_rate' => '1.15',
                'bank_amount' => 112_00,
                'method' => 'bank_transfer',
            ]);
        }],

        // ── Phase 5: banking and reconciliation ───────────────────────────────
        'create an entry from a bank statement line (POST /bank-statement-lines/{id}/create-entry)' => [function () {
            $bank = SalesFixtures::bank();
            $statement = BankingFixtures::import($bank, [['2026-03-15', 'MONTHLY FEE', '', '-12.00', '-12.00']]);
            $line = BankingFixtures::line($statement);

            return fn () => app(MatchStatementLine::class)->execute($line, [], [
                'account_id' => LedgerFixtures::account('5600'),
                'description' => 'Bank fee',
            ]);
        }],
    ];
}

it('rejects every posting path into a closed or locked period', function (Closure $path, PeriodStatus $status): void {
    $attempt = $path();
    app(TransitionPeriod::class)->execute(LedgerFixtures::period('2026-03-15'), $status);
    $postedBefore = JournalEntry::query()->where('status', 'posted')->count();

    expect($attempt)->toThrow(PeriodNotOpen::class)
        ->and(JournalEntry::query()->where('status', 'posted')->count())->toBe($postedBefore);
})->with(postingPaths())->with([PeriodStatus::Closed, PeriodStatus::Locked])->group('invariants');

it('rejects a posting into a closed period over HTTP with a stable code', function (): void {
    app(TransitionPeriod::class)->execute(LedgerFixtures::period('2026-03-15'), PeriodStatus::Closed);

    $draftId = $this->actingAsMember($this->user, $this->tenant)
        ->postJson('/api/v1/journal-entries', LedgerFixtures::payload(date: '2026-03-15'))
        ->assertCreated()
        ->json('data.id');

    $this->postJson("/api/v1/journal-entries/{$draftId}/post")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'period_not_open');
})->group('invariants');

it('posts again once a closed period is reopened, but never once it is locked', function (): void {
    $period = LedgerFixtures::period('2026-03-15');
    $transition = app(TransitionPeriod::class);

    $transition->execute($period, PeriodStatus::Closed);
    $transition->execute($period, PeriodStatus::Open);
    expect(LedgerFixtures::post(1_000, '2026-03-15')->isPosted())->toBeTrue();

    $transition->execute($period, PeriodStatus::Locked);
    expect(fn () => $transition->execute($period, PeriodStatus::Open))
        ->toThrow(InvalidPeriodTransition::class);
})->group('invariants');

it('is backed by the database: flipping a draft to posted in a closed period with raw SQL fails', function (): void {
    $draft = app(CreateDraftEntry::class)->execute(
        EntryInput::toEntry(LedgerFixtures::payload(date: '2026-03-15'), new Currency('USD')),
    );
    $period = LedgerFixtures::period('2026-03-15');
    DB::table('periods')->where('id', $period->id)->update(['status' => 'closed']);

    DB::table('journal_entries')->where('id', $draft->id)->update([
        'status' => 'posted', 'period_id' => $period->id, 'entry_number' => 1, 'posted_at' => now(),
    ]);
})->throws(QueryException::class, 'period_not_open')->group('invariants');

it('is backed by the database: an entry cannot be posted into a period that does not contain its date', function (): void {
    $draft = app(CreateDraftEntry::class)->execute(
        EntryInput::toEntry(LedgerFixtures::payload(date: '2026-03-15'), new Currency('USD')),
    );

    DB::table('journal_entries')->where('id', $draft->id)->update([
        'status' => 'posted', 'period_id' => LedgerFixtures::period('2026-07-15')->id, 'entry_number' => 1, 'posted_at' => now(),
    ]);
})->throws(QueryException::class, 'period_not_open')->group('invariants');

it('is backed by the database: a locked period cannot be unlocked with raw SQL', function (): void {
    $period = LedgerFixtures::period('2026-03-15');
    app(TransitionPeriod::class)->execute($period, PeriodStatus::Locked);

    DB::table('periods')->where('id', $period->id)->update(['status' => 'open']);
})->throws(QueryException::class, 'invalid_period_transition')->group('invariants');
