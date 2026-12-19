<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Payments\AllocatePayment;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\ReversePayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DatedActionRequest;
use App\Http\Requests\Documents\ListDocumentsRequest;
use App\Http\Requests\Payments\AllocatePaymentRequest;
use App\Http\Requests\Payments\PaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Payments (FR-5). There is no update or delete: a payment is reversed
 * (FR-5.4). A double-submitted payment is what Idempotency-Key prevents.
 */
final class PaymentController extends Controller
{
    public function index(ListDocumentsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Payment::class);

        $query = self::withSettlement(Payment::query())->with(['customer', 'vendor', 'bankAccount']);

        if ($request->filled('direction')) {
            $query->where('direction', $request->string('direction')->toString());
        }
        if ($request->filled('party_id')) {
            // Customer and vendor ids overlap: the direction (required with
            // party_id here) says which one is meant.
            $column = $request->string('direction')->toString() === 'made' ? 'vendor_id' : 'customer_id';
            $query->where($column, $request->integer('party_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('from')) {
            $query->where('payment_date', '>=', $request->string('from')->toString());
        }
        if ($request->filled('to')) {
            $query->where('payment_date', '<=', $request->string('to')->toString());
        }
        if ($request->filled('q')) {
            $like = '%'.addcslashes($request->string('q')->toString(), '%_\\').'%';
            $query->where(fn ($q) => $q->where('number', 'ilike', $like)->orWhere('reference', 'ilike', $like));
        }

        $sort = $request->string('sort', '-date')->toString();
        $column = match (ltrim($sort, '-')) {
            'number' => 'number',
            'total' => 'amount_minor',
            default => 'payment_date',
        };
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        return PaymentResource::collection(
            $query->orderBy($column, $direction)->orderBy('id', $direction)->paginate($request->integer('per_page', 50)),
        );
    }

    public function show(Payment $payment): PaymentResource
    {
        Gate::authorize('view', $payment);

        return $this->resource($payment);
    }

    public function store(PaymentRequest $request, RecordPayment $record): JsonResponse
    {
        Gate::authorize('create', Payment::class);

        return $this->resource($record->execute($request->payload()))->response()->setStatusCode(201);
    }

    public function allocate(AllocatePaymentRequest $request, Payment $payment, AllocatePayment $allocate): PaymentResource
    {
        Gate::authorize('post', $payment);

        $allocate->execute(
            $payment,
            $request->allocationsPayload(),
            $request->filled('date') ? CarbonImmutable::parse($request->string('date')->toString()) : null,
        );

        return $this->resource($payment);
    }

    public function reverse(DatedActionRequest $request, Payment $payment, ReversePayment $reverse): PaymentResource
    {
        Gate::authorize('post', $payment);

        return $this->resource($reverse->execute($payment, $request->actionDate()));
    }

    private function resource(Payment $payment): PaymentResource
    {
        return new PaymentResource(self::withSettlement(Payment::query())
            ->with(['customer', 'vendor', 'bankAccount', 'allocations.invoice', 'allocations.bill'])
            ->findOrFail($payment->id));
    }

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    private static function withSettlement(Builder $query): Builder
    {
        return $query->withSum(['allocations as allocated_minor' => fn ($q) => $q->whereNull('reversed_at')], 'amount_minor');
    }
}
