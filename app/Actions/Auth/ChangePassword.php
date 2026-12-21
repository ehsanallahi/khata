<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Exceptions\DemoPasswordLocked;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sets a user's new password. The request has already checked the current
 * one. Other sessions end on their next request: Sanctum's AuthenticateSession
 * compares the password hash each session stored, and this session stores the
 * new one as the response leaves. The remember-me token is replaced too, so a
 * "keep me signed in" cookie on another device stops working.
 *
 * In the public demo the logins are shared, so passwords are fixed.
 */
final class ChangePassword
{
    public function execute(Session $session, User $user, string $newPassword): void
    {
        if (config('khata.demo')) {
            throw new DemoPasswordLocked;
        }

        DB::transaction(function () use ($user, $newPassword): void {
            $user->forceFill([
                'password' => $newPassword,
                'remember_token' => Str::random(60),
            ])->save();
        });

        $session->regenerate();
    }
}
