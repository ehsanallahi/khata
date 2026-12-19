<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Documents\DeleteDraftDocument;
use App\Actions\Documents\VoidDocument;
use App\Actions\Sales\IssueInvoice;
use App\Actions\Sales\SaveInvoiceDraft;
use App\Actions\Sales\SendInvoice;
use App\Documents\DocumentSearch;
use App\Documents\InvoicePdf;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DatedActionRequest;
use App\Http\Requests\Documents\ListDocumentsRequest;
use App\Http\Requests\Sales\InvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Jobs\RenderInvoicePdf;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Invoices (FR-3, §7). PATCH and DELETE touch drafts only; a posted invoice
 * answers 422 document_not_draft and is voided or credited instead.
 */
final class InvoiceController extends Controller
{
    public function index(ListDocumentsRequest $request, DocumentSearch $search): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Invoice::class);

        $query = $search->apply(self::withSettlement(Invoice::query())->with('customer'), $request->validated(), [
            'date' => 'issue_date', 'party' => 'customer_id', 'posted' => 'issued',
            'allocation' => 'invoice_id', 'total' => 'total_minor', 'due' => 'due_date',
        ]);

        return InvoiceResource::collection($query->paginate($request->integer('per_page', 50)));
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        Gate::authorize('view', $invoice);

        return $this->resource($invoice);
    }

    public function store(InvoiceRequest $request, SaveInvoiceDraft $save): JsonResponse
    {
        Gate::authorize('create', Invoice::class);

        return $this->resource($save->execute(null, $request->payload()))->response()->setStatusCode(201);
    }

    public function update(InvoiceRequest $request, Invoice $invoice, SaveInvoiceDraft $save): InvoiceResource
    {
        Gate::authorize('update', $invoice);

        return $this->resource($save->execute($invoice, $request->payload()));
    }

    public function destroy(Invoice $invoice, DeleteDraftDocument $delete): Response
    {
        Gate::authorize('delete', $invoice);

        $delete->execute($invoice);

        return response()->noContent();
    }

    public function issue(Invoice $invoice, IssueInvoice $issue): InvoiceResource
    {
        Gate::authorize('post', $invoice);

        return $this->resource($issue->execute($invoice));
    }

    public function void(DatedActionRequest $request, Invoice $invoice, VoidDocument $void): InvoiceResource
    {
        Gate::authorize('post', $invoice);

        $void->execute($invoice, $request->actionDate());

        return $this->resource($invoice);
    }

    public function send(Invoice $invoice, SendInvoice $send): InvoiceResource
    {
        Gate::authorize('post', $invoice);

        return $this->resource($send->execute($invoice));
    }

    /**
     * §7: a signed URL to the rendered PDF. Rendering is queued; until the
     * file exists the answer is 202 and the client asks again.
     */
    public function pdf(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);

        if (! InvoicePdf::exists($invoice)) {
            RenderInvoicePdf::dispatch($invoice->tenant_id, $invoice->id);
        }

        if (! InvoicePdf::exists($invoice)) {
            return new JsonResponse(['meta' => ['status' => 'rendering']], 202);
        }

        $expires = now()->addMinutes((int) config('khata.signed_url_minutes'));

        return new JsonResponse(['meta' => [
            'status' => 'ready',
            'url' => URL::temporarySignedRoute('invoices.pdf.download', $expires, ['invoice' => $invoice->id]),
            'expires_at' => $expires->toIso8601String(),
        ]]);
    }

    /**
     * Behind a signature *and* the session and tenant: a leaked link is
     * useless to anyone who cannot already see the invoice.
     */
    public function downloadPdf(Invoice $invoice): StreamedResponse
    {
        Gate::authorize('view', $invoice);

        abort_unless(InvoicePdf::exists($invoice), 404);

        return InvoicePdf::disk()->download(
            InvoicePdf::path($invoice),
            ($invoice->number ?? "draft-{$invoice->id}").'.pdf',
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
        );
    }

    private function resource(Invoice $invoice): InvoiceResource
    {
        $fresh = self::withSettlement(Invoice::query())
            ->with(['customer', 'lines.account', 'lines.taxRate', 'allocations.payment', 'allocations.creditNote'])
            ->findOrFail($invoice->id);

        return new InvoiceResource($fresh);
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    private static function withSettlement(Builder $query): Builder
    {
        return $query->withSum(['allocations as allocated_minor' => fn ($q) => $q->whereNull('reversed_at')], 'amount_minor');
    }
}
