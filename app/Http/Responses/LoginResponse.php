<?php

namespace App\Http\Responses;

use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    /**
     * After login: admin goes to /admin, owner goes to /my.
     *
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $this->rememberChosenLocale($request);

        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false]);
        }

        // Logged in with a temporary password: create your own first.
        return $request->user()->must_change_password
            ? redirect()->route('password.create')
            : redirect()->to($request->user()->homePath());
    }

    /**
     * A language picked on the login page (kept in the session) is saved on the account that logs in,
     * unless it already has one: notifications and WhatsApp messages follow the saved language.
     */
    private function rememberChosenLocale(Request $request): void
    {
        $user = $request->user();
        $chosen = $request->hasSession() ? $request->session()->get('locale') : null;

        if ($user !== null && ! Locales::isSupported($user->locale) && Locales::isSupported($chosen)) {
            $user->update(['locale' => $chosen]);
        }
    }
}
