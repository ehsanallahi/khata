<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use LogicException;

final class LogOut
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

    public function execute(Session $session): void
    {
        $this->guard->logout();
        $session->invalidate();
        $session->regenerateToken();
    }
}
