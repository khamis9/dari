<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * The one-time setup link sent on WhatsApp: "Create your password", then logged in.
 */
class SetupPasswordController extends Controller
{
    public function show(Request $request, User $user): View
    {
        $state = AccountSetup::linkState($request, $user);

        return view('pages.auth.setup-password', [
            'user' => $user,
            'state' => $state,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse|View
    {
        if (AccountSetup::linkState($request, $user) !== 'valid') {
            return $this->show($request, $user);
        }

        $validated = $request->validate(
            ['password' => AccountSetup::passwordRules($user)],
            [],
            ['password' => __('Password')],
        );

        AccountSetup::complete($user, $validated['password']);

        // Whoever was logged in on this phone before, the new user is now.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->to($user->homePath());
    }
}
