<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A deactivated account is logged out on its next request. A user who logged in with a temporary
 * password reaches nothing but "Create your password" (and log out, language switch) until done.
 */
class EnsureAccountIsUsable
{
    /** Routes open while a new password is still required. */
    private const ALLOWED_DURING_CHANGE = ['password.create', 'password.create.store', 'logout', 'locale.update', 'manifest', 'documents.shared.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->isDeactivated()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort_if($request->expectsJson(), 401);

            return redirect()->route('login')->with('status', __('This account has been deactivated.'));
        }

        if ($user->must_change_password && ! $request->routeIs(...self::ALLOWED_DURING_CHANGE)) {
            abort_if($request->expectsJson() || $request->hasHeader('X-Livewire'), 403);

            return redirect()->route('password.create');
        }

        return $next($request);
    }
}
