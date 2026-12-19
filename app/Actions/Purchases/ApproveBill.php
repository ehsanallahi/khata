<?php

declare(strict_types=1);

namespace App\Actions\Purchases;

use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Documents\DocumentPoster;
use App\Documents\SystemAccounts;
use App\Models\Bill;
use App\Models\Vendor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * FR-4.1: approve a draft bill, posting Dr expense per line / Dr tax
 * recoverable per rate / Cr payable.
 */
final readonly class ApproveBill
{
    public function __construct(
        private DocumentPoster $poster,
        private SystemAccounts $systemAccounts,
        private AuditLogger $audit,
    ) {}

    public function execute(Bill $bill): Bill
    {
        return DB::transaction(function () use ($bill): Bill {
            $locked = Bill::query()->lockForUpdate()->findOrFail($bill->id);
            $before = $locked->auditSnapshot();
            $vendor = Vendor::query()->findOrFail($locked->vendor_id);

            $this->poster->post(
                $locked,
                $vendor->payable_account_id ?? $this->systemAccounts->id(SystemAccounts::PAYABLE),
                'Bill',
                $vendor->name,
                ['approved_at' => CarbonImmutable::now()],
            );

            $this->audit->record(AuditEvent::Approved, $locked, $before, $locked->auditSnapshot());

            return $locked;
        });
    }
}
