<?php

declare(strict_types=1);

namespace App\Documents;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Support\MoneyFormatter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RaviStack\Ledger\Money\Money;

/**
 * Renders an invoice to PDF (FR-3.3) and knows where the file lives.
 *
 * The path includes the invoice's updated_at, so any change (a draft edit,
 * issuing, voiding) gets a fresh file and a stale one is never served.
 * Rendering removes the invoice's older files.
 */
final class InvoicePdf
{
    public static function path(Invoice $invoice): string
    {
        return sprintf('invoices/%d/%d-%d.pdf', $invoice->tenant_id, $invoice->id, $invoice->updated_at->getTimestamp());
    }

    public static function disk(): Filesystem
    {
        return Storage::disk((string) config('khata.documents_disk'));
    }

    public static function exists(Invoice $invoice): bool
    {
        return self::disk()->exists(self::path($invoice));
    }

    public static function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['customer', 'lines.taxRate']);
        $tenant = Tenant::query()->findOrFail($invoice->tenant_id);
        $money = static fn (int $amount): string => MoneyFormatter::format(Money::of($amount, $invoice->currency));

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'tenant' => $tenant,
            'money' => $money,
        ])->setPaper('a4');

        $disk = self::disk();
        $path = self::path($invoice);

        foreach ($disk->files(dirname($path)) as $old) {
            if (str_starts_with(basename($old), "{$invoice->id}-") && $old !== $path) {
                $disk->delete($old);
            }
        }

        $disk->put($path, $pdf->output());

        return $path;
    }
}
