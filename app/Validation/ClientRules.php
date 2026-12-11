<?php

namespace App\Validation;

use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Validation shared by every form that creates or edits a client (or concierge) account.
 */
final class ClientRules
{
    /**
     * Phone is required, checked after User::normalizePhone() so "03 123 456" and "+961 3 123456" collide.
     *
     * @return list<string|Closure>
     */
    public static function phone(?int $ignoreId = null): array
    {
        return ['required', 'string', 'max:32', function (string $attribute, mixed $value, Closure $fail) use ($ignoreId): void {
            $phone = User::normalizePhone((string) $value);

            // A number typed as foreign must be long enough not to be mistaken for a Lebanese one.
            $tooShortForeign = User::foreignDigits((string) $value) !== null && ! User::isForeignPhone($phone);

            if ($tooShortForeign || strlen($phone) < 8 || strlen($phone) > 15) {
                $fail(__('Enter a valid phone number.'));

                return;
            }

            if (User::where('phone', $phone)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
                $fail(__('This phone number is already used by another account.'));
            }
        }];
    }

    /**
     * Optional username. It must contain a letter: an all-digit login is looked up as a phone number.
     *
     * @return list<string|Unique>
     */
    public static function username(?int $ignoreId = null): array
    {
        return [
            'nullable', 'string', 'max:50',
            'regex:/^[a-z0-9._-]+$/',
            'not_regex:/^[0-9\s+\-().]+$/',
            Rule::unique('users', 'username')->ignore($ignoreId),
        ];
    }

    /**
     * Clients and concierges: at least 8 characters, no other rules. The admin keeps the strong default.
     *
     * @return list<string>
     */
    public static function password(): array
    {
        return ['required', 'string', 'min:8'];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(string $usernameField = 'username'): array
    {
        return [
            $usernameField.'.regex' => __('Use only English letters, numbers, dots, dashes or underscores.'),
            $usernameField.'.not_regex' => __('The username must contain at least one letter.'),
        ];
    }
}
