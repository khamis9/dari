<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\Admin\AccountReady;
use App\Validation\ClientRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Every user creates their own password; nobody else ever knows it. The manager sends a one-time
 * setup link (signed, single-use, 7 days) or, as a fallback, a temporary password that must be
 * replaced right after login.
 */
class AccountSetup
{
    public const LINK_DAYS = 7;

    /**
     * A new setup link. Older links stop working, the old password too, and the user's sessions end.
     */
    public static function newLink(User $user): string
    {
        $token = Str::random(48);

        self::reset($user, [
            'setup_token' => hash('sha256', $token),
            'password' => Str::random(64), // nobody knows it: the user creates theirs from the link
            'must_change_password' => false,
        ]);

        return URL::temporarySignedRoute('password.setup', now()->addDays(self::LINK_DAYS), [
            'user' => $user->id,
            'token' => $token,
        ]);
    }

    /**
     * Fallback without WhatsApp: a temporary password, shown once, replaced right after login.
     * Setup links stop working and the user's sessions end.
     */
    public static function temporaryPassword(User $user): string
    {
        // Easy to read out and type on a phone: no 0/o, 1/l/i.
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $password = '';
        for ($i = 0; $i < 10; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        self::reset($user, [
            'setup_token' => null,
            'password' => $password,
            'must_change_password' => true,
        ]);

        return $password;
    }

    /**
     * The user's own password, from the setup link or the forced change after a temporary password.
     */
    public static function complete(User $user, string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'password_set_at' => now(),
            'must_change_password' => false,
            'setup_token' => null,
        ])->save();

        AccountReady::sendFor($user);
    }

    public static function deactivate(User $user): void
    {
        $user->forceFill([
            'deactivated_at' => now(),
            'setup_token' => null,
            'remember_token' => Str::random(60),
        ])->save();

        self::endSessions($user);
    }

    /**
     * valid, expired, or used (also: replaced by a newer link, or the account was deactivated).
     * A link whose signature does not match (edited by hand) is refused with 403.
     */
    public static function linkState(Request $request, User $user): string
    {
        abort_unless(URL::hasCorrectSignature($request), 403);

        if (! URL::signatureHasNotExpired($request)) {
            return 'expired';
        }

        $token = (string) $request->query('token', '');

        if ($user->isDeactivated() || $user->setup_token === null || ! hash_equals($user->setup_token, hash('sha256', $token))) {
            return 'used';
        }

        return 'valid';
    }

    /**
     * Clients and concierges: at least 8 characters. Admins also get the strong default rule in production.
     *
     * @return list<mixed>
     */
    public static function passwordRules(User $user): array
    {
        return $user->role === Role::Admin
            ? ['required', 'string', 'min:8', Password::default()]
            : ClientRules::password();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function reset(User $user, array $attributes): void
    {
        // A new password hash also ends sessions on any session driver (AuthenticateSession).
        $user->forceFill($attributes + [
            'password_set_at' => null,
            'remember_token' => Str::random(60),
        ])->save();

        self::endSessions($user);
    }

    private static function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }
}
