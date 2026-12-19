<?php

declare(strict_types=1);

namespace Tests\Support\Sales;

use App\Actions\Accounts\CreateAccount;
use App\Actions\BankAccounts\SaveBankAccount;
use App\Actions\Customers\SaveCustomer;
use App\Actions\ExchangeRates\RecordExchangeRate;
use App\Actions\Payments\RecordPayment;
use App\Actions\Purchases\ApproveBill;
use App\Actions\Purchases\SaveBillDraft;
use App\Actions\Sales\IssueInvoice;
use App\Actions\Sales\SaveInvoiceDraft;
use App\Actions\TaxRates\SaveTaxRate;
use App\Actions\Vendors\SaveVendor;
use App\Models\BankAccount;
use App\Models\Bill;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\TaxRate;
use App\Models\Vendor;
use App\Tenancy\TenantContext;
use RaviStack\Ledger\Account\AccountType;
use Tests\Support\Ledger\LedgerFixtures;

/**
 * Builders for sales and purchases tests. Call inside a tenant context
 * (LedgerFixtures::actAs). Amounts are minor units.
 */
final class SalesFixtures
{
    public static function customer(string $currency = 'USD', string $name = 'Acme Ltd', ?string $email = 'billing@acme.test'): Customer
    {
        return app(SaveCustomer::class)->execute(null, [
            'name' => $name,
            'email' => $email,
            'currency' => $currency,
            'payment_terms_days' => 30,
        ]);
    }

    public static function vendor(string $currency = 'USD', string $name = 'Office Supplies Co'): Vendor
    {
        return app(SaveVendor::class)->execute(null, ['name' => $name, 'currency' => $currency, 'payment_terms_days' => 14]);
    }

    public static function taxRate(string $rate = '17.5000', string $name = 'VAT'): TaxRate
    {
        return app(SaveTaxRate::class)->execute(null, ['name' => $name, 'rate' => $rate]);
    }

    public static function bank(): BankAccount
    {
        return BankAccount::query()->whereHas('account', fn ($q) => $q->where('code', '1120'))->firstOrFail();
    }

    /** A bank account on a new ledger account restricted to $currency. */
    public static function foreignBank(string $currency): BankAccount
    {
        $account = app(CreateAccount::class)->execute(
            code: '1130',
            name: "Bank — {$currency} account",
            type: AccountType::Asset,
            parentId: LedgerFixtures::account('1100'),
            currency: $currency,
        );

        return app(SaveBankAccount::class)->execute(null, ['name' => "{$currency} account", 'account_id' => $account->id, 'currency' => $currency]);
    }

    public static function rate(string $currency, string $rate, string $date = '2026-01-01'): void
    {
        app(RecordExchangeRate::class)->execute($currency, app(TenantContext::class)->tenant()->base_currency, $rate, $date);
    }

    /**
     * @param  list<array{0: int, 1?: string, 2?: TaxRate|null, 3?: string}>  $lines  [unit price, quantity, tax rate, income account code]
     * @return array{customer_id: int, issue_date: string, fx_rate: string|null, discount: int, lines: list<array{description: string, quantity: string, unit_price: int, account_id: int, tax_rate_id: int|null}>}
     */
    public static function invoicePayload(Customer $customer, array $lines = [[100_00]], string $date = '2026-07-15', int $discount = 0, ?string $fxRate = null): array
    {
        return [
            'customer_id' => $customer->id,
            'issue_date' => $date,
            'fx_rate' => $fxRate,
            'discount' => $discount,
            'lines' => array_map(static fn (array $line): array => [
                'description' => 'Consulting',
                'quantity' => $line[1] ?? '1',
                'unit_price' => $line[0],
                'account_id' => LedgerFixtures::account($line[3] ?? '4100'),
                'tax_rate_id' => isset($line[2]) ? $line[2]->id : null,
            ], $lines),
        ];
    }

    /**
     * @param  list<array{0: int, 1?: string, 2?: TaxRate|null, 3?: string}>  $lines
     */
    public static function issuedInvoice(Customer $customer, array $lines = [[100_00]], string $date = '2026-07-15', int $discount = 0, ?string $fxRate = null): Invoice
    {
        $draft = app(SaveInvoiceDraft::class)->execute(null, self::invoicePayload($customer, $lines, $date, $discount, $fxRate));

        return app(IssueInvoice::class)->execute($draft);
    }

    public static function approvedBill(Vendor $vendor, int $amount = 50_00, string $date = '2026-07-10', ?TaxRate $tax = null, ?string $fxRate = null): Bill
    {
        $draft = app(SaveBillDraft::class)->execute(null, [
            'vendor_id' => $vendor->id,
            'bill_date' => $date,
            'fx_rate' => $fxRate,
            'lines' => [[
                'description' => 'Paper',
                'quantity' => '1',
                'unit_price' => $amount,
                'account_id' => LedgerFixtures::account('5500'),
                'tax_rate_id' => $tax?->id,
            ]],
        ]);

        return app(ApproveBill::class)->execute($draft);
    }

    /**
     * @param  list<array{document_id: int, amount: int}>  $allocations
     */
    public static function received(Customer $customer, int $amount, array $allocations = [], string $date = '2026-07-20', ?string $fxRate = null, ?BankAccount $bank = null): Payment
    {
        return app(RecordPayment::class)->execute([
            'direction' => 'received',
            'party_id' => $customer->id,
            'payment_date' => $date,
            'bank_account_id' => ($bank ?? self::bank())->id,
            'amount' => $amount,
            'fx_rate' => $fxRate,
            'method' => 'bank_transfer',
            'allocations' => $allocations,
        ]);
    }

    /**
     * @param  list<array{document_id: int, amount: int}>  $allocations
     */
    public static function made(Vendor $vendor, int $amount, array $allocations = [], string $date = '2026-07-20', ?string $fxRate = null, ?BankAccount $bank = null): Payment
    {
        return app(RecordPayment::class)->execute([
            'direction' => 'made',
            'party_id' => $vendor->id,
            'payment_date' => $date,
            'bank_account_id' => ($bank ?? self::bank())->id,
            'amount' => $amount,
            'fx_rate' => $fxRate,
            'method' => 'bank_transfer',
            'allocations' => $allocations,
        ]);
    }
}
