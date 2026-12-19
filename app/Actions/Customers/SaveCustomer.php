<?php

declare(strict_types=1);

namespace App\Actions\Customers;

use App\Actions\Records\SaveRecord;
use App\Exceptions\PartyInUse;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;

/**
 * Create or update a customer. Documents take the customer's currency, so
 * the currency is fixed once any document or payment exists.
 */
final readonly class SaveCustomer
{
    public function __construct(private SaveRecord $save) {}

    /**
     * @param  array{name?: string, email?: string|null, billing_address?: array<string, string|null>|null, currency?: string, payment_terms_days?: int, receivable_account_id?: int|null, is_archived?: bool}  $attributes
     */
    public function execute(?Customer $customer, array $attributes): Customer
    {
        return $this->save->execute($customer ?? new Customer, $attributes, function (Customer $customer): void {
            if ($customer->exists && $customer->isDirty('currency') && self::hasDocuments($customer->id)) {
                throw new PartyInUse('The customer has documents, so its currency cannot change.');
            }
        });
    }

    private static function hasDocuments(int $customerId): bool
    {
        return Invoice::query()->where('customer_id', $customerId)->exists()
            || CreditNote::query()->where('customer_id', $customerId)->exists()
            || Payment::query()->where('customer_id', $customerId)->exists();
    }
}
