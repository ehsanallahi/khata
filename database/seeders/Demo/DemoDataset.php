<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Actions\BankAccounts\SaveBankAccount;
use App\Actions\Banking\FinaliseReconciliation;
use App\Actions\Banking\ImportStatement;
use App\Actions\Banking\MatchStatementLine;
use App\Actions\Banking\SaveBankRule;
use App\Actions\Banking\StartReconciliation;
use App\Actions\Customers\SaveCustomer;
use App\Actions\Documents\VoidDocument;
use App\Actions\ExchangeRates\RecordExchangeRate;
use App\Actions\Journal\PostJournalEntry;
use App\Actions\Payments\RecordPayment;
use App\Actions\Periods\CloseFiscalYear;
use App\Actions\Periods\OpenFiscalYear;
use App\Actions\Periods\RevalueForeignBalances;
use App\Actions\Periods\TransitionPeriod;
use App\Actions\Purchases\ApproveBill;
use App\Actions\Purchases\RecordExpense;
use App\Actions\Purchases\SaveBillDraft;
use App\Actions\Sales\AllocateCreditNote;
use App\Actions\Sales\IssueCreditNote;
use App\Actions\Sales\IssueInvoice;
use App\Actions\Sales\SaveCreditNoteDraft;
use App\Actions\Sales\SaveInvoiceDraft;
use App\Actions\TaxRates\SaveTaxRate;
use App\Actions\Tenants\CreateTenant;
use App\Actions\Vendors\SaveVendor;
use App\Documents\Settlement;
use App\Enums\FiscalYearStatus;
use App\Enums\TenantRole;
use App\Models\Account;
use App\Models\BankAccount;
use App\Models\BankStatementLine;
use App\Models\Bill;
use App\Models\Customer;
use App\Models\FiscalYear;
use App\Models\Invoice;
use App\Models\Period;
use App\Models\TaxRate;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vendor;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use RaviStack\Ledger\Journal\JournalEntryBuilder;
use RaviStack\Ledger\Money\Currency;
use RaviStack\Ledger\Money\Money;
use RaviStack\Ledger\Period\PeriodStatus;

/**
 * The demo tenant (SRS §6 "Demo data"): twelve months of trading for Demo
 * Trading Co, built entirely through the application's actions, so every
 * invariant the app enforces holds for the demo data too.
 *
 *  - 40 customers (one in EUR, paying into the USD account: cross-currency
 *    receipts at a rising rate, so realised FX is a gain), 16 vendors
 *  - 300 invoices: drafts, voids, credited, paid, part-paid and overdue
 *  - 200 bills, card and cash expenses, quarterly petty-cash top-ups, an opening capital entry
 *  - the fiscal year that has ended revalued and closed into retained earnings
 *  - the operating account's statements for the last two full months: the
 *    first reconciled and finalised, the second imported and left unmatched,
 *    with a bank fee a rule proposes, an interest credit, a deposit with no
 *    ledger entry yet, and a receipt the bank has not cleared
 *
 * Deterministic for a given $today: a fixed mt_rand seed drives every choice,
 * and history is laid out relative to $today so the demo always looks current.
 */
final class DemoDataset
{
    public const string SLUG = 'demo-trading';

    private const int SEED = 20_26_12;

    private CarbonImmutable $start;

    /** @var array<string, int> account code → id */
    private array $accounts = [];

    private BankAccount $bank;

    private BankAccount $cash;

    private TaxRate $tax;

    /** @var list<Customer> */
    private array $customers = [];

    private Customer $euroCustomer;

    /** @var array<string, array{vendor: Vendor, account: string, min: int, max: int}> */
    private array $vendors = [];

    /** @var array<string, string> Y-m-d → EUR/USD rate */
    private array $eurRates = [];

    private function __construct(private readonly CarbonImmutable $today) {}

    /**
     * Create the demo users and tenant and fill it. Returns null when the
     * tenant already exists: seeding twice changes nothing.
     */
    public static function seed(CarbonImmutable $today): ?Tenant
    {
        $owner = self::user('owner@khata.test', 'Demo Owner');

        if (Tenant::query()->where('slug', self::SLUG)->exists()) {
            return null;
        }

        $tenant = app(CreateTenant::class)->execute(
            name: 'Demo Trading Co',
            baseCurrency: 'USD',
            fiscalYearStartMonth: 7,
            timezone: 'Asia/Karachi',
            owner: $owner,
            slug: self::SLUG,
        );

        foreach ([['accountant@khata.test', 'Demo Accountant', TenantRole::Accountant], ['viewer@khata.test', 'Demo Viewer', TenantRole::Viewer]] as [$email, $name, $role]) {
            $tenant->users()->syncWithoutDetaching([self::user($email, $name)->id => ['role' => $role->value]]);
        }

        app(TenantContext::class)->runAs($tenant, fn () => (new self($today))->build());

        return $tenant;
    }

    private static function user(string $email, string $name): User
    {
        return User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
    }

    private function build(): void
    {
        mt_srand(self::SEED);
        $this->start = $this->today->startOfMonth()->subMonths(11);

        $this->openFiscalYears();
        $this->referenceData();
        $this->openingBalances();
        $this->sales();
        $this->purchases();
        $this->expenses();
        $this->closeEndedYears();
        $this->banking();
        $this->closeReconciledMonths();
    }

    // ── Setup ────────────────────────────────────────────────────────────────

    private function openFiscalYears(): void
    {
        $startMonth = app(TenantContext::class)->tenant()->fiscal_year_start_month;
        $year = $this->start->month >= $startMonth ? $this->start->year : $this->start->year - 1;

        for (; $year <= $this->today->year; $year++) {
            $startsOn = CarbonImmutable::create($year, $startMonth, 1);
            if ($startsOn !== null && $startsOn->lte($this->today) && ! FiscalYear::query()->where('starts_on', $startsOn->format('Y-m-d'))->exists()) {
                app(OpenFiscalYear::class)->execute($year);
            }
        }
    }

    private function referenceData(): void
    {
        $this->accounts = Account::query()->pluck('id', 'code')->map(fn (mixed $id): int => (int) $id)->all();
        $this->bank = BankAccount::query()->where('account_id', $this->account('1120'))->firstOrFail();
        $this->cash = BankAccount::query()->where('account_id', $this->account('1110'))->firstOrFail();
        $this->tax = app(SaveTaxRate::class)->execute(null, ['name' => 'Sales tax 8%', 'rate' => '8.0000']);

        // EUR/USD drifts up from about 1.07 to 1.14 over the year, quoted on
        // the 1st and 15th: invoices raised early settle later at a better
        // rate, so the EUR customer's realised FX is a gain.
        for ($day = $this->start; $day->lte($this->today); $day = $day->addDays(1)) {
            if ($day->day !== 1 && $day->day !== 15) {
                continue;
            }
            $months = $this->start->diffInMonths($day);
            $rate = number_format(1.07 + 0.006 * $months + mt_rand(-20, 20) / 10_000, 4, '.', '');
            $this->eurRates[$day->format('Y-m-d')] = $rate;
            app(RecordExchangeRate::class)->execute('EUR', 'USD', $rate, $day->format('Y-m-d'));
        }

        $names = [
            'Acme Ltd', 'Bluebird Cafe', 'Cedar & Pine Interiors', 'Delta Logistics', 'Evergreen Clinic', 'Fable Books',
            'Granite Builders', 'Harbor Fitness', 'Indigo Design Studio', 'Juniper Foods', 'Kestrel Aviation', 'Lumen Lighting',
            'Maple Dental', 'Northwind Traders', 'Orchid Florists', 'Pioneer Schools', 'Quartz Analytics', 'Riverbend Hotel',
            'Summit Outdoor', 'Tidewater Marine', 'Union Street Bakery', 'Vantage Realty', 'Willow Vet Care', 'Xenon Labs',
            'Yellowtail Sushi', 'Zephyr Cycles', 'Atlas Printing', 'Beacon Legal', 'Copperleaf Spa', 'Driftwood Gallery',
            'Ember Coffee Roasters', 'Foxglove Nursery', 'Golden Gate Movers', 'Hillside Pharmacy', 'Ironclad Security',
            'Jade Garden Restaurant', 'Keystone Accounting', 'Lighthouse Media', 'Meridian Travel',
        ];
        foreach ($names as $name) {
            $this->customers[] = app(SaveCustomer::class)->execute(null, [
                'name' => $name,
                'email' => 'accounts@'.strtolower((string) preg_replace('/[^a-z]+/i', '', $name)).'.test',
                'currency' => 'USD',
                'payment_terms_days' => [14, 30, 30, 45][mt_rand(0, 3)],
            ]);
        }
        $this->euroCustomer = app(SaveCustomer::class)->execute(null, [
            'name' => 'Berlin Optik GmbH',
            'email' => 'buchhaltung@berlinoptik.test',
            'currency' => 'EUR',
            'payment_terms_days' => 30,
        ]);

        $vendors = [
            'Downtown Properties' => ['5200', 3_200_00, 3_200_00],
            'City Power & Water' => ['5400', 280_00, 520_00],
            'Metro Telecom' => ['5400', 140_00, 190_00],
            'Paper Trail Supplies' => ['5500', 60_00, 640_00],
            'Brightline Wholesale' => ['5100', 900_00, 6_500_00],
            'Coastal Distributors' => ['5100', 700_00, 4_800_00],
            'Prime Components' => ['5100', 400_00, 3_900_00],
            'Hart & Cole LLP' => ['5700', 600_00, 2_400_00],
            'Ledger Advisory' => ['5700', 450_00, 1_200_00],
            'Skyway Travel' => ['5800', 180_00, 1_600_00],
            'Swift Couriers' => ['5100', 45_00, 380_00],
            'CloudDesk Software' => ['5500', 99_00, 99_00],
            'Office Hub Furniture' => ['5500', 150_00, 1_900_00],
            'Payroll Partners' => ['5300', 21_500_00, 23_800_00],
            'Green Clean Services' => ['5500', 220_00, 220_00],
            'Fleet Fuel Cards' => ['5800', 120_00, 640_00],
        ];
        foreach ($vendors as $name => [$account, $min, $max]) {
            $this->vendors[$name] = [
                'vendor' => app(SaveVendor::class)->execute(null, ['name' => $name, 'currency' => 'USD', 'payment_terms_days' => [14, 30][mt_rand(0, 1)]]),
                'account' => $account,
                'min' => $min,
                'max' => $max,
            ];
        }
    }

    private function openingBalances(): void
    {
        $base = new Currency('USD');
        $entry = (new JournalEntryBuilder($base, $this->start->toDateTimeImmutable(), 'Opening capital introduced'))
            ->debit($this->account('1120'), Money::of(60_000_00, $base))
            ->debit($this->account('1110'), Money::of(1_500_00, $base))
            ->credit($this->account('3100'), Money::of(61_500_00, $base))
            ->reference('OPEN')
            ->build();

        app(PostJournalEntry::class)->execute($entry);
    }

    // ── Sales ────────────────────────────────────────────────────────────────

    private function sales(): void
    {
        $catalogue = [
            ['Consulting — strategy session', '4200', 450_00, 1_800_00],
            ['Implementation services', '4200', 800_00, 4_500_00],
            ['Monthly support retainer', '4200', 600_00, 1_200_00],
            ['Training workshop', '4200', 950_00, 2_400_00],
            ['LED panel 600×600', '4100', 42_00, 68_00],
            ['Smart thermostat', '4100', 129_00, 189_00],
            ['Commercial fixture kit', '4100', 310_00, 520_00],
            ['Replacement parts', '4100', 15_00, 95_00],
            ['Optical sensor module', '4100', 210_00, 380_00],
        ];

        $days = max(1, (int) $this->start->diffInDays($this->today));
        $dates = [];
        for ($i = 0; $i < 300; $i++) {
            $dates[] = $this->start->addDays(mt_rand(0, $days - 1));
        }
        usort($dates, static fn (CarbonImmutable $a, CarbonImmutable $b): int => $a <=> $b);

        foreach ($dates as $index => $date) {
            // Every 25th invoice goes to the EUR customer: twelve in the year.
            $customer = $index % 25 === 7 ? $this->euroCustomer : $this->customers[mt_rand(0, count($this->customers) - 1)];
            $foreign = $customer->currency === 'EUR';
            $lines = [];

            foreach (range(1, mt_rand(1, 3)) as $_) {
                [$description, $account, $min, $max] = $catalogue[mt_rand(0, count($catalogue) - 1)];
                $service = $account === '4200';
                $lines[] = [
                    'description' => $description,
                    'quantity' => (string) ($service ? 1 : mt_rand(1, 6)),
                    'unit_price' => $foreign ? intdiv(mt_rand($min, $max), 100) * 100 : mt_rand($min, $max),
                    'account_id' => $this->account($account),
                    'tax_rate_id' => ! $foreign && mt_rand(1, 10) <= 6 ? $this->tax->id : null,
                ];
            }

            $draft = app(SaveInvoiceDraft::class)->execute(null, [
                'customer_id' => $customer->id,
                'issue_date' => $date->format('Y-m-d'),
                'lines' => $lines,
            ]);

            $age = (int) $date->diffInDays($this->today);
            $roll = mt_rand(1, 100);

            // Recent drafts the user has not issued yet.
            if ($age <= 30 && ! $foreign && $roll <= 25) {
                continue;
            }

            $invoice = app(IssueInvoice::class)->execute($draft);

            if (! $foreign && $roll > 97) {
                app(VoidDocument::class)->execute($invoice, $this->dateBetween($date, $date->addDays(5)));

                continue;
            }

            if (! $foreign && $roll > 92 && $age > 10) {
                $this->creditPart($invoice, $date);
            }

            $this->collect($invoice, $date, $age);
        }

        // One customer paid twice by mistake: an unapplied credit on account.
        $acme = $this->customers[0];
        $this->receive($acme, 750_00, [], $this->today->subDays(12));
    }

    private function creditPart(Invoice $invoice, CarbonImmutable $date): void
    {
        $line = $invoice->lines()->firstOrFail();
        $creditDate = $this->dateBetween($date->addDays(2), $date->addDays(8));
        $draft = app(SaveCreditNoteDraft::class)->execute(null, [
            'customer_id' => $invoice->customer_id,
            'invoice_id' => $invoice->id,
            'issue_date' => $creditDate->format('Y-m-d'),
            'reference' => "Credit against {$invoice->number}",
            'lines' => [[
                'description' => 'Discount agreed: '.$line->description,
                'quantity' => '1',
                'unit_price' => max(1_00, intdiv((int) $line->unit_price_minor * 20, 100)),
                'account_id' => (int) $line->account_id,
                'tax_rate_id' => $line->tax_rate_id,
            ]],
        ]);
        $credit = app(IssueCreditNote::class)->execute($draft);
        $amount = min(Settlement::open($invoice->fresh() ?? $invoice), Settlement::unallocated($credit));

        if ($amount > 0) {
            app(AllocateCreditNote::class)->execute($credit, $invoice, $amount, $creditDate);
        }
    }

    /**
     * Past due: most paid around the due date, some in part, some not at all
     * (the aged receivables report needs overdue items). Not yet due: a few
     * paid early.
     */
    private function collect(Invoice $invoice, CarbonImmutable $date, int $age): void
    {
        $invoice->refresh();
        $open = Settlement::open($invoice);
        $due = $invoice->due_date ?? $date->addDays(30);
        $roll = mt_rand(1, 100);

        if ($open <= 0) {
            return;
        }

        if ($due->lt($this->today)) {
            if ($roll <= 8 && $age < 200) {
                return;
            }
            $paidOn = $this->dateBetween($due->subDays(10), $due->addDays(12));
            $amount = $roll <= 15 ? intdiv($open * mt_rand(30, 70), 100) : $open;
        } elseif ($roll <= 25) {
            $paidOn = $this->dateBetween($date->addDays(1), $this->today->subDay());
            $amount = $open;
        } else {
            return;
        }

        $customer = $invoice->customer()->firstOrFail();
        $this->receive($customer, $amount, [['document_id' => $invoice->id, 'amount' => $amount]], $paidOn);
    }

    /**
     * @param  list<array{document_id: int, amount: int}>  $allocations
     */
    private function receive(Customer $customer, int $amount, array $allocations, CarbonImmutable $date): void
    {
        $data = [
            'direction' => 'received',
            'party_id' => $customer->id,
            'payment_date' => $date->format('Y-m-d'),
            'bank_account_id' => $this->bank->id,
            'amount' => $amount,
            'method' => ['bank_transfer', 'bank_transfer', 'card', 'cheque'][mt_rand(0, 3)],
            'reference' => null,
            'allocations' => $allocations,
        ];

        if ($customer->currency === 'EUR') {
            // EUR into the USD account: the bank converts at the day's rate
            // less a small spread, posted as a conversion difference.
            $rate = $this->eurRateOn($date);
            $data['method'] = 'bank_transfer';
            $data['bank_amount'] = intdiv($amount * (int) round(((float) $rate - 0.004) * 10_000), 10_000);
        }

        app(RecordPayment::class)->execute($data);
    }

    private function eurRateOn(CarbonImmutable $date): string
    {
        $latest = '1.0700';
        foreach ($this->eurRates as $day => $rate) {
            if ($day > $date->format('Y-m-d')) {
                break;
            }
            $latest = $rate;
        }

        return $latest;
    }

    // ── Purchases ────────────────────────────────────────────────────────────

    private function purchases(): void
    {
        $bills = [];
        $months = (int) $this->start->diffInMonths($this->today->startOfMonth()) + 1;

        // The monthly overheads: rent, power, phone, payroll, cleaning, software.
        foreach (['Downtown Properties', 'City Power & Water', 'Metro Telecom', 'Payroll Partners', 'Green Clean Services', 'CloudDesk Software'] as $name) {
            for ($m = 0; $m < $months; $m++) {
                $day = $this->start->addMonths($m)->addDays(mt_rand(0, 4));
                if ($day->lt($this->today)) {
                    $bills[] = [$name, $day];
                }
            }
        }

        // The rest are stock, fees and travel, spread across the year.
        $others = ['Paper Trail Supplies', 'Brightline Wholesale', 'Coastal Distributors', 'Prime Components', 'Hart & Cole LLP', 'Ledger Advisory', 'Skyway Travel', 'Swift Couriers', 'Office Hub Furniture', 'Fleet Fuel Cards'];
        $days = max(1, (int) $this->start->diffInDays($this->today));
        while (count($bills) < 200) {
            $bills[] = [$others[mt_rand(0, count($others) - 1)], $this->start->addDays(mt_rand(0, $days - 1))];
        }
        usort($bills, static fn (array $a, array $b): int => $a[1] <=> $b[1]);

        foreach ($bills as $index => [$name, $date]) {
            $spec = $this->vendors[$name];
            $amount = $spec['min'] === $spec['max'] ? $spec['min'] : mt_rand($spec['min'], $spec['max']);
            $draft = app(SaveBillDraft::class)->execute(null, [
                'vendor_id' => $spec['vendor']->id,
                'bill_date' => $date->format('Y-m-d'),
                'vendor_reference' => strtoupper(substr((string) preg_replace('/[^a-z]/i', '', $name), 0, 3)).'-'.(1000 + $index),
                'lines' => [[
                    'description' => $name.' — '.$date->format('M Y'),
                    'quantity' => '1',
                    'unit_price' => $amount,
                    'account_id' => $this->account($spec['account']),
                    'tax_rate_id' => null,
                ]],
            ]);

            $age = (int) $date->diffInDays($this->today);
            if ($age <= 20 && mt_rand(1, 100) <= 35) {
                continue; // awaiting approval
            }

            $bill = app(ApproveBill::class)->execute($draft);
            $this->pay($bill, $date);
        }
    }

    private function pay(Bill $bill, CarbonImmutable $date): void
    {
        $due = $bill->due_date ?? $date->addDays(30);

        if ($due->gte($this->today) || mt_rand(1, 100) <= 7) {
            return; // not due yet, or overdue and unpaid
        }

        $open = Settlement::open($bill);
        app(RecordPayment::class)->execute([
            'direction' => 'made',
            'party_id' => $bill->vendor_id,
            'payment_date' => $this->dateBetween($due->subDays(5), $due->addDays(3))->format('Y-m-d'),
            'bank_account_id' => $this->bank->id,
            'amount' => $open,
            'method' => 'bank_transfer',
            'reference' => $bill->vendor_reference,
            'allocations' => [['document_id' => $bill->id, 'amount' => $open]],
        ]);
    }

    private function expenses(): void
    {
        $months = (int) $this->start->diffInMonths($this->today->startOfMonth()) + 1;

        $base = new Currency('USD');

        for ($m = 0; $m < $months; $m++) {
            // Petty cash is topped up from the bank each quarter, so the
            // cash account never runs below zero.
            if ($m % 3 === 0) {
                $topUp = (new JournalEntryBuilder($base, $this->start->addMonths($m)->toDateTimeImmutable(), 'Petty cash top-up'))
                    ->debit($this->account('1110'), Money::of(400_00, $base))
                    ->credit($this->account('1120'), Money::of(400_00, $base))
                    ->reference('PETTY')
                    ->build();
                app(PostJournalEntry::class)->execute($topUp);
            }

            foreach ([['Team lunch', '5800', $this->cash, 40_00, 160_00], ['Taxi to client site', '5800', $this->cash, 18_00, 65_00], ['Printer toner', '5500', $this->bank, 85_00, 140_00]] as [$what, $account, $paidFrom, $min, $max]) {
                $day = $this->start->addMonths($m)->addDays(mt_rand(3, 25));
                if ($day->gte($this->today)) {
                    continue;
                }
                app(RecordExpense::class)->execute([
                    'bank_account_id' => $paidFrom->id,
                    'expense_date' => $day->format('Y-m-d'),
                    'lines' => [['description' => $what, 'quantity' => '1', 'unit_price' => mt_rand($min, $max), 'account_id' => $this->account($account)]],
                ]);
            }
        }
    }

    // ── Month-end and year-end ───────────────────────────────────────────────

    /**
     * Every fiscal year that has ended: revalue its last month's open EUR
     * balances, then close it into retained earnings (FR-8.2).
     */
    private function closeEndedYears(): void
    {
        $ended = FiscalYear::query()
            ->where('status', FiscalYearStatus::Open)
            ->where('ends_on', '<', $this->today->format('Y-m-d'))
            ->orderBy('starts_on')
            ->get();

        foreach ($ended as $year) {
            $last = Period::query()->where('fiscal_year_id', $year->id)->orderByDesc('starts_on')->firstOrFail();
            app(RevalueForeignBalances::class)->execute($last);
            app(CloseFiscalYear::class)->execute($year);
        }
    }

    private function closeReconciledMonths(): void
    {
        $through = $this->today->startOfMonth()->subMonths(2)->endOfMonth()->format('Y-m-d');

        Period::query()
            ->where('status', PeriodStatus::Open)
            ->where('ends_on', '<=', $through)
            ->orderBy('starts_on')
            ->get()
            ->each(fn (Period $period) => app(TransitionPeriod::class)->execute($period, PeriodStatus::Closed));
    }

    // ── Banking ──────────────────────────────────────────────────────────────

    /**
     * Statements for the last two full months. Every ledger movement on the
     * operating account shows up a day or two later on the statement (within
     * the same month), described the way a bank would.
     */
    private function banking(): void
    {
        $first = $this->today->startOfMonth()->subMonths(2);
        $second = $first->addMonth();

        // Reconciliation starts here: everything before is taken as cleared.
        $opening = $this->ledgerBalance($first->subDay());
        app(SaveBankAccount::class)->execute($this->bank, [
            'opening_balance_minor' => $opening,
            'reconcile_from' => $first->format('Y-m-d'),
        ]);

        $rule = app(SaveBankRule::class)->execute(null, [
            'name' => 'Monthly account fee',
            'match_field' => 'description',
            'match_operator' => 'contains',
            'match_value' => 'account fee',
            'target_account_id' => $this->account('5600'),
            'set_description' => 'Bank account fee',
        ]);

        // Month one: import, match everything, finalise.
        $movements = $this->movements($first);
        $rows = array_map(fn (array $m): array => [$m['date'], $m['description'], $m['reference'], $m['amount']], $movements);
        $rows[] = [$first->endOfMonth()->format('Y-m-d'), 'MONTHLY ACCOUNT FEE', '', -15_00];
        $statement = $this->import($rows, $opening, 'statement-'.$first->format('Y-m').'.csv');

        $lines = BankStatementLine::query()->where('bank_statement_id', $statement['id'])->orderBy('id')->get()->values();
        $reconciliation = app(StartReconciliation::class)->execute($this->bank, $first->endOfMonth(), $statement['closing']);

        foreach ($lines as $i => $line) {
            if (isset($movements[$i])) {
                app(MatchStatementLine::class)->execute($line, [$movements[$i]['journal_line_id']]);
            } else {
                app(MatchStatementLine::class)->execute($line, [], ['account_id' => $this->account('5600'), 'description' => 'Bank account fee', 'rule_id' => $rule->id]);
            }
        }
        app(FinaliseReconciliation::class)->execute($reconciliation->refresh());

        // Month two: imported, nothing matched yet. One receipt has not
        // cleared; the bank shows a fee, interest and a deposit the books lack.
        $movements = $this->movements($second);
        $uncleared = null;
        foreach ($movements as $i => $m) {
            if ($m['amount'] > 0) {
                $uncleared = $i;
                break;
            }
        }
        $rows = [];
        foreach ($movements as $i => $m) {
            if ($i !== $uncleared) {
                $rows[] = [$m['date'], $m['description'], $m['reference'], $m['amount']];
            }
        }
        $end = $second->endOfMonth();
        $rows[] = [$end->subDays(9)->format('Y-m-d'), 'TRANSFER FROM J SMITH', 'FT88213', 250_00];
        $rows[] = [$end->format('Y-m-d'), 'INTEREST CREDIT', '', 3_12];
        $rows[] = [$end->format('Y-m-d'), 'MONTHLY ACCOUNT FEE', '', -15_00];
        usort($rows, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $this->import($rows, $statement['closing'], 'statement-'.$second->format('Y-m').'.csv');
    }

    private function ledgerBalance(CarbonImmutable $asOf): int
    {
        return (int) DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.account_id', $this->bank->account_id)
            ->where('e.status', 'posted')
            ->where('e.entry_date', '<=', $asOf->format('Y-m-d'))
            ->sum(DB::raw('l.debit_minor - l.credit_minor'));
    }

    /**
     * @return list<array{date: string, description: string, reference: string, amount: int, journal_line_id: int}>
     */
    private function movements(CarbonImmutable $month): array
    {
        $end = $month->endOfMonth();
        $rows = DB::table('journal_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->leftJoin('payments as p', fn ($join) => $join->on('p.journal_entry_id', '=', 'e.id'))
            ->leftJoin('customers as c', 'c.id', '=', 'p.customer_id')
            ->leftJoin('vendors as v', 'v.id', '=', 'p.vendor_id')
            ->where('l.account_id', $this->bank->account_id)
            ->where('e.status', 'posted')
            ->whereBetween('e.entry_date', [$month->format('Y-m-d'), $end->format('Y-m-d')])
            ->orderBy('e.entry_date')
            ->orderBy('l.id')
            ->get(['l.id', 'e.entry_date', 'e.reference', 'e.description', 'l.debit_minor', 'l.credit_minor', 'p.number', 'c.name as customer', 'v.name as vendor']);

        $movements = [];
        foreach ($rows as $row) {
            $date = CarbonImmutable::parse((string) $row->entry_date)->addDays(mt_rand(0, 2))->min($end);
            $party = $row->customer ?? $row->vendor;
            $description = $party !== null
                ? strtoupper((string) $party).' '.($row->number ?? '')
                : strtoupper((string) $row->description);
            $movements[] = [
                'date' => $date->format('Y-m-d'),
                'description' => trim($description),
                'reference' => (string) ($row->number ?? $row->reference ?? ''),
                'amount' => (int) $row->debit_minor - (int) $row->credit_minor,
                'journal_line_id' => (int) $row->id,
            ];
        }

        usort($movements, static fn (array $a, array $b): int => [$a['date'], $a['journal_line_id']] <=> [$b['date'], $b['journal_line_id']]);

        return $movements;
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: int}>  $rows  date, description, reference, signed amount in cents
     * @return array{id: int, closing: int}
     */
    private function import(array $rows, int $opening, string $filename): array
    {
        $balance = $opening;
        $csv = ['Date,Description,Reference,Amount,Balance'];
        foreach ($rows as [$date, $description, $reference, $amount]) {
            $balance += $amount;
            $csv[] = implode(',', [$date, '"'.str_replace('"', "'", $description).'"', $reference, self::decimal($amount), self::decimal($balance)]);
        }

        $statement = app(ImportStatement::class)->execute($this->bank, implode("\n", $csv)."\n", $filename, [
            'delimiter' => ',',
            'header_rows' => 1,
            'date_column' => 0,
            'date_format' => 'Y-m-d',
            'description_columns' => [1],
            'reference_column' => 2,
            'amount_mode' => 'signed',
            'amount_column' => 3,
            'in_column' => null,
            'out_column' => null,
            'negate' => false,
            'balance_column' => 4,
            'decimal_separator' => '.',
        ]);

        return ['id' => $statement->id, 'closing' => $balance];
    }

    private function account(string $code): int
    {
        return $this->accounts[$code] ?? throw new LogicException("The demo chart has no account {$code}.");
    }

    private static function decimal(int $minor): string
    {
        return ($minor < 0 ? '-' : '').intdiv(abs($minor), 100).'.'.str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);
    }

    private function dateBetween(CarbonImmutable $from, CarbonImmutable $to): CarbonImmutable
    {
        $to = $to->min($this->today->subDay());
        $from = $from->min($to);
        $span = (int) $from->diffInDays($to);

        return $from->addDays($span <= 0 ? 0 : mt_rand(0, $span));
    }
}
