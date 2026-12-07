<?php

namespace App\Concerns;

use App\Models\User;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Validation shared by every form that creates or edits an owner account.
 */
trait OwnerValidationRules
{
    /**
     * Phone is required, checked after User::normalizePhone() so "03 123 456" and "+961 3 123456" collide.
     *
     * @return array<int, mixed>
     */
    protected function ownerPhoneRules(?int $ignoreId = null): array
    {
        return ['required', 'string', 'max:32', function (string $attribute, mixed $value, Closure $fail) use ($ignoreId): void {
            $phone = User::normalizePhone((string) $value);

            if (strlen($phone) < 8 || strlen($phone) > 15) {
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
     * @return array<int, mixed>
     */
    protected function ownerUsernameRules(?int $ignoreId = null): array
    {
        return [
            'nullable', 'string', 'max:50',
            'regex:/^[a-z0-9._-]+$/',
            'not_regex:/^[0-9\s+\-().]+$/',
            Rule::unique('users', 'username')->ignore($ignoreId),
        ];
    }

    /**
     * Owners: at least 8 characters, no other rules. The admin keeps the strong default.
     *
     * @return array<int, mixed>
     */
    protected function ownerPasswordRules(): array
    {
        return ['required', 'string', 'min:8'];
    }

    /**
     * @return array<string, string>
     */
    protected function ownerValidationMessages(string $usernameField = 'username'): array
    {
        return [
            $usernameField.'.regex' => __('Use only English letters, numbers, dots, dashes or underscores.'),
            $usernameField.'.not_regex' => __('The username must contain at least one letter.'),
        ];
    }
}
