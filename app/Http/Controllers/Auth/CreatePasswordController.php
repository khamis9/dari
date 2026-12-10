<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AccountSetup;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * After logging in with a temporary password: the user creates their own before anything else.
 */
class CreatePasswordController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->user()->must_change_password) {
            return redirect()->to($request->user()->homePath());
        }

        return view('pages.auth.setup-password', [
            'user' => $request->user(),
            'state' => 'valid',
            'action' => route('password.create.store'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->must_change_password) {
            return redirect()->to($user->homePath());
        }

        $validated = $request->validate(
            ['password' => [...AccountSetup::passwordRules($user), function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                if (Hash::check((string) $value, $user->password)) {
                    $fail(__('Choose a new password, not the temporary one.'));
                }
            }]],
            [],
            ['password' => __('Password')],
        );

        AccountSetup::complete($user, $validated['password']);

        // Keep this session (AuthenticateSession stores the new password hash after the request).
        $request->session()->regenerate();

        return redirect()->to($user->homePath());
    }
}
