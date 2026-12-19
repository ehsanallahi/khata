<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyKeyInFlight;
use App\Exceptions\IdempotencyKeyReused;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * §7: a write carrying an Idempotency-Key runs once; a repeat with the same
 * key gets the original response back, marked Idempotent-Replayed. This is
 * what stops a double-clicked "post" or a retried request on a flaky
 * connection from writing twice.
 *
 * The key is claimed with an insert that commits before the request runs,
 * so a concurrent duplicate finds the claim and is told to retry (409)
 * rather than racing the first. Only outcomes worth repeating are kept:
 * successes and domain or validation refusals (422). Anything else — a
 * server error, a 403 — releases the key so the client can try again.
 *
 * Keys belong to one user in one tenant. Rows are pruned after a day.
 */
final readonly class EnforceIdempotency
{
    public const string HEADER = 'Idempotency-Key';

    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(self::HEADER);

        if ($key === null || $request->isMethodSafe()) {
            return $next($request);
        }

        if ($key === '' || strlen($key) > 255) {
            throw ValidationException::withMessages([
                'idempotency_key' => __('validation.idempotency_key'),
            ]);
        }

        $userId = $request->user()?->getAuthIdentifier();
        if (! is_int($userId)) {
            return $next($request);
        }

        $scope = ['tenant_id' => $this->context->id(), 'user_id' => $userId, 'key' => $key];
        $hash = hash('sha256', $request->method()."\n".$request->path()."\n".$request->getContent());

        $claimed = DB::table('idempotency_keys')->insertOrIgnore([...$scope, 'request_hash' => $hash]) === 1;

        if (! $claimed) {
            return $this->replay($scope, $hash);
        }

        $response = $next($request);
        $status = $response->getStatusCode();
        $body = $response->getContent();

        if ($body !== false && (($status >= 200 && $status < 300) || $status === 422)) {
            DB::table('idempotency_keys')->where($scope)->update([
                'response_status' => $status,
                'response_body' => $body,
                'response_content_type' => $response->headers->get('Content-Type'),
            ]);
        } else {
            DB::table('idempotency_keys')->where($scope)->delete();
        }

        return $response;
    }

    /**
     * @param  array{tenant_id: int, user_id: int, key: string}  $scope
     */
    private function replay(array $scope, string $hash): Response
    {
        /** @var object{request_hash: string, response_status: int|null, response_body: string|null, response_content_type: string|null}|null $stored */
        $stored = DB::table('idempotency_keys')->where($scope)->first();

        // Released between our insert and this read: the first attempt failed.
        if ($stored === null) {
            throw new IdempotencyKeyInFlight;
        }

        if (! hash_equals($stored->request_hash, $hash)) {
            throw new IdempotencyKeyReused;
        }

        if ($stored->response_status === null) {
            throw new IdempotencyKeyInFlight;
        }

        return new Response((string) $stored->response_body, $stored->response_status, array_filter([
            'Content-Type' => $stored->response_content_type,
            'Idempotent-Replayed' => 'true',
        ]));
    }
}
