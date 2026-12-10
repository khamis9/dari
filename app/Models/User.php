<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\Locales;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * @property int $id
 * @property string $name
 * @property Role $role
 * @property string $username
 * @property string $phone
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string|null $locale
 * @property string $password
 * @property string|null $remember_token
 * @property string|null $setup_token
 * @property bool $must_change_password
 * @property CarbonImmutable|null $password_set_at
 * @property CarbonImmutable|null $deactivated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'username', 'phone', 'email', 'locale', 'password'])]
#[Hidden(['password', 'remember_token', 'setup_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    /**
     * Notifications are written in the user's saved language, Arabic when none was chosen yet.
     */
    public const NOTIFICATION_LOCALE = 'ar';

    /**
     * Notifications and push subscriptions point at their user without a foreign key (polymorphic):
     * they go with the user, so none is ever left behind.
     */
    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            $user->notifications()->delete();
            $user->pushSubscriptions()->delete();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_set_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * Usernames are case-insensitive: always stored lowercase.
     */
    public function setUsernameAttribute(string $value): void
    {
        $this->attributes['username'] = Str::lower(trim(self::toLatinDigits($value)));
    }

    /**
     * Phones are stored as digits only so that "03 123 456" and "03123456" match.
     */
    public function setPhoneAttribute(string $value): void
    {
        $this->attributes['phone'] = self::normalizePhone($value);
    }

    /**
     * An empty email is stored as NULL (the unique index allows many NULLs, not many '').
     */
    public function setEmailAttribute(?string $value): void
    {
        $value = $value === null ? null : Str::lower(trim($value));

        $this->attributes['email'] = $value === '' ? null : $value;
    }

    /**
     * Normalize to Lebanese national format (03123456): digits only (Arabic-Indic
     * digits converted), country code 961 / 00961 removed, leading 0 restored on any 7-digit number.
     */
    public static function normalizePhone(string $phone): string
    {
        // Convert Arabic/Persian digits first, before any other normalization.
        $digits = preg_replace('/\D+/', '', self::toLatinDigits($phone)) ?? '';

        // Strip the Lebanon country code: 00961... or 961...
        if (str_starts_with($digits, '00961')) {
            $digits = substr($digits, 5);
        } elseif (str_starts_with($digits, '961')) {
            $digits = substr($digits, 3);
        }

        // 7 digits is a number without its leading 0 (mobile 3xxxxxx, landline 1xxxxxx, ...).
        if (strlen($digits) === 7) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    /**
     * International format without "+", for wa.me links: 03123456 -> 9613123456.
     */
    public static function toInternationalPhone(string $phone): string
    {
        return '961'.ltrim(self::normalizePhone($phone), '0');
    }

    /**
     * Grouped for reading: "03123456" -> "03 123 456". Other lengths are shown as stored.
     */
    public static function displayPhone(string $phone): string
    {
        return preg_match('/^(\d{2})(\d{3})(\d{3})$/', $phone, $m) === 1 ? "{$m[1]} {$m[2]} {$m[3]}" : $phone;
    }

    public function whatsappPhone(): string
    {
        return self::toInternationalPhone($this->phone);
    }

    /**
     * A free username built from a phone: "owner03123456", then "owner03123456-2", ...
     * It starts with letters so login never mistakes it for a phone number.
     */
    public static function uniqueUsernameFromPhone(string $phone, ?int $ignoreId = null): string
    {
        $base = 'owner'.self::normalizePhone($phone);
        $username = $base;

        for ($i = 2; static::where('username', $username)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $username = $base.'-'.$i;
        }

        return $username;
    }

    /**
     * Find the user for a login identifier: a phone number OR a username.
     */
    public static function findForLogin(string $login): ?self
    {
        // Convert Arabic/Persian digits first, before any other normalization.
        $login = trim(self::toLatinDigits($login));

        // Only digits and common phone punctuation: treat as a phone number.
        if (preg_match('/^[0-9\s+\-().]+$/', $login) === 1) {
            return static::where('phone', self::normalizePhone($login))->first();
        }

        return static::where('username', Str::lower($login))->first();
    }

    /**
     * Convert Arabic-Indic (U+0660-0669) and Persian (U+06F0-06F9) digits to 0-9.
     * Matches by code point, so it does not depend on this file's encoding.
     */
    public static function toLatinDigits(string $value): string
    {
        return preg_replace_callback(
            '/[\x{0660}-\x{0669}\x{06F0}-\x{06F9}]/u',
            fn (array $m): string => (string) ((mb_ord($m[0]) & 0x0F)),
            $value,
        ) ?? $value;
    }

    /**
     * Language of the notifications sent to this user (Laravel applies it to every channel).
     */
    public function preferredLocale(): string
    {
        return Locales::isSupported($this->locale) ? $this->locale : self::NOTIFICATION_LOCALE;
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /**
     * invited (has not created a password yet), active, or deactivated.
     */
    public function accountStatus(): string
    {
        return match (true) {
            $this->isDeactivated() => 'deactivated',
            $this->password_set_at === null => 'invited',
            default => 'active',
        };
    }

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    /**
     * Where this user lands after login.
     */
    public function homePath(): string
    {
        return $this->role->homePath();
    }

    /**
     * Apartments this user owns (an owner can have several).
     *
     * @return HasMany<Apartment, $this>
     */
    public function apartments(): HasMany
    {
        return $this->hasMany(Apartment::class, 'owner_id');
    }

    /**
     * First letter of the name, for the header avatar: "Georges" -> "G", "رامي حداد" -> "ر".
     */
    public function initial(): string
    {
        return Str::upper(Str::substr(trim($this->name), 0, 1));
    }

    /**
     * First name, for the greeting: "Georges Abi Nader" -> "Georges".
     */
    public function firstName(): string
    {
        return Str::before(trim($this->name).' ', ' ');
    }
}
