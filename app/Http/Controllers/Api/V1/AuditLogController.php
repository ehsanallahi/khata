<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\ListAuditLogsRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * GET /audit-logs (FR-8.5). Read-only by design: §6 says the audit log has
 * no delete route, and it has no write route either.
 */
final class AuditLogController extends Controller
{
    public function index(ListAuditLogsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('view-audit-log');

        $sort = $request->string('sort', '-created_at')->toString();
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $logs = AuditLog::query()
            ->with('user')
            ->when($request->filled('auditable_type'), fn (Builder $q) => $q
                ->where('auditable_type', $request->string('auditable_type')->toString())
                ->where('auditable_id', $request->integer('auditable_id')))
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction)
            ->paginate($request->integer('per_page', 50));

        return AuditLogResource::collection($logs);
    }
}
