<?php

namespace App\Validation;

use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Validation of the Settings profile form (name and optional email).
 */
final class ProfileRules
{
    /**
     * @return array<string, list<string|Unique>>
     */
    public static function profile(?int $userId = null): array
    {
        return [
            'name' => self::name(),
            'email' => self::email($userId),
        ];
    }

    /**
     * @return list<string>
     */
    public static function name(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * @return list<string|Unique>
     */
    public static function email(?int $userId = null): array
    {
        return [
            'nullable',
            'string',
            'email',
            'max:255',
            Rule::unique(User::class)->ignore($userId),
        ];
    }
}
