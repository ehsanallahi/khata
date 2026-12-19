<?php

declare(strict_types=1);

namespace App\Actions\Vendors;

use App\Actions\Records\SaveRecord;
use App\Exceptions\PartyInUse;
use App\Models\Bill;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Vendor;

/**
 * Create or update a vendor. Its currency is fixed once any bill, expense
 * or payment exists.
 */
final readonly class SaveVendor
{
    public function __construct(private SaveRecord $save) {}

    /**
     * @param  array{name?: string, email?: string|null, currency?: string, payment_terms_days?: int, payable_account_id?: int|null, is_archived?: bool}  $attributes
     */
    public function execute(?Vendor $vendor, array $attributes): Vendor
    {
        return $this->save->execute($vendor ?? new Vendor, $attributes, function (Vendor $vendor): void {
            if ($vendor->exists && $vendor->isDirty('currency') && self::hasDocuments($vendor->id)) {
                throw new PartyInUse('The vendor has documents, so its currency cannot change.');
            }
        });
    }

    private static function hasDocuments(int $vendorId): bool
    {
        return Bill::query()->where('vendor_id', $vendorId)->exists()
            || Expense::query()->where('vendor_id', $vendorId)->exists()
            || Payment::query()->where('vendor_id', $vendorId)->exists();
    }
}
