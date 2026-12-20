<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\ChangePassword;
use App\Actions\Auth\LogIn;
use App\Actions\Auth\LogOut;
use App\Actions\Auth\SwitchTenant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\SwitchTenantRequest;
use App\Http\Resources\SessionResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AuthController extends Controller
{
    public function login(LoginRequest $request, LogIn $logIn): SessionResource
    {
        $user = $logIn->execute(
            $request->session(),
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->boolean('remember'),
        );

        return new SessionResource($user);
    }

    public function logout(Request $request, LogOut $logOut): Response
    {
        $logOut->execute($request->session());

        return response()->noContent();
    }

    public function me(Request $request): SessionResource
    {
        return new SessionResource($this->user($request));
    }

    public function changePassword(ChangePasswordRequest $request, ChangePassword $changePassword): Response
    {
        $changePassword->execute($request->session(), $this->user($request), $request->string('password')->toString());

        return response()->noContent();
    }

    public function switchTenant(SwitchTenantRequest $request, SwitchTenant $switchTenant): SessionResource
    {
        $user = $this->user($request);

        $switchTenant->execute($request->session(), $user, $request->integer('tenant_id'));

        return new SessionResource($user);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
