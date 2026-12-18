<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Tenancy\SessionKeys;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Authenticates a user into the session and selects their first tenant.
 */
final class LogIn
{
    private readonly StatefulGuard $guard;

    public function __construct(AuthFactory $auth)
    {
        $guard = $auth->guard('web');
        if (! $guard instanceof StatefulGuard) {
            throw new LogicException('The web guard must be stateful.');
        }

        $this->guard = $guard;
    }

    public function execute(Session $session, string $email, string $password, bool $remember = false): User
    {
        if (! $this->guard->attempt(['email' => $email, 'password' => $password], $remember)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $session->regenerate();

        /** @var User $user */
        $user = $this->guard->user();

        $firstTenantId = $user->tenants()->orderBy('tenants.id')->value('tenants.id');

        if ($firstTenantId !== null) {
            $session->put(SessionKeys::TENANT_ID, (int) $firstTenantId);
        } else {
            $session->forget(SessionKeys::TENANT_ID);
        }

        return $user;
    }
}
