<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Periods\RevalueForeignBalances;
use App\Actions\Periods\TransitionPeriod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Periods\ListPeriodsRequest;
use App\Http\Resources\JournalEntryResource;
use App\Http\Resources\PeriodResource;
use App\Models\Period;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use RaviStack\Ledger\Period\PeriodStatus;

/**
 * FR-8.1 period close (SRS §7 /periods). Close and reopen are reversible;
 * lock is permanent, and a database trigger keeps it so.
 */
final class PeriodController extends Controller
{
    public function index(ListPeriodsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Period::class);

        $sort = $request->string('sort', 'starts_on')->toString();

        $periods = Period::query()
            ->with('fiscalYear')
            ->when($request->filled('fiscal_year'), fn (Builder $q) => $q->where('fiscal_year_id', $request->integer('fiscal_year')))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')->toString()))
            ->orderBy('starts_on', str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->paginate($request->integer('per_page', 50));

        return PeriodResource::collection($periods);
    }

    public function close(Period $period, TransitionPeriod $transition): PeriodResource
    {
        Gate::authorize('close', $period);

        return $this->resource($transition->execute($period, PeriodStatus::Closed));
    }

    public function reopen(Period $period, TransitionPeriod $transition): PeriodResource
    {
        Gate::authorize('reopen', $period);

        return $this->resource($transition->execute($period, PeriodStatus::Open));
    }

    public function lock(Period $period, TransitionPeriod $transition): PeriodResource
    {
        Gate::authorize('lock', $period);

        return $this->resource($transition->execute($period, PeriodStatus::Locked));
    }

    /**
     * §3: revalue open foreign balances at the period end. 201 with the
     * revaluation entry (its reversal is linked from it), or 204 when there
     * was nothing foreign open.
     */
    public function revalue(Period $period, RevalueForeignBalances $revalue): JsonResponse|Response
    {
        Gate::authorize('revalue', $period);

        $result = $revalue->execute($period);

        if ($result === null) {
            return response()->noContent();
        }

        return (new JournalEntryResource($result['entry']->load(['lines.account', 'reversal'])))->response()->setStatusCode(201);
    }

    private function resource(Period $period): PeriodResource
    {
        return new PeriodResource($period->load('fiscalYear'));
    }
}
