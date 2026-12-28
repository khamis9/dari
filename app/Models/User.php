<?php

namespace App\Models;

use App\Enums\AdminAlert;
use App\Enums\Role;
use App\Support\Locales;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * @property list<string>|null $muted_alerts Admin notification types turned off.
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
            // One by one, so their photo files are deleted too (the database cascade would leave them).
            Announcement::where('client_id', $user->id)->get()->each->delete();
            Service::where('client_id', $user->id)->get()->each->delete();
            $user->contract?->delete();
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
            'muted_alerts' => 'array',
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
     * The stored form of a phone, digits only (Arabic-Indic digits converted).
     * A foreign number typed with + or 00 keeps its country code: "+965 5123 4567" -> 96551234567.
     * Everything else is Lebanese national format (03123456): country code 961 / 00961 removed,
     * leading 0 restored on any 7-digit number.
     */
    public static function normalizePhone(string $phone): string
    {
        // Convert Arabic/Persian digits first, before any other normalization.
        $phone = self::toLatinDigits($phone);

        $foreign = self::foreignDigits($phone);
        if ($foreign !== null) {
            return $foreign;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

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
     * The digits (country code first) of a number typed with + or 00 and a country code other
     * than Lebanon's; null for anything else.
     */
    public static function foreignDigits(string $phone): ?string
    {
        // "(0)" is the trunk zero some write after the country code: +33 (0)6... is +33 6...
        $compact = preg_replace('/[^\d+]+/', '', str_replace('(0)', '', self::toLatinDigits($phone))) ?? '';

        return preg_match('/^(?:\+|00)(?!961)([1-9]\d*)$/', $compact, $m) === 1 ? $m[1] : null;
    }

    /**
     * Whether a stored phone is a foreign one. Lebanese numbers are stored with a leading 0 or as
     * 8 digits; foreign ones start with their country code and have at least 9 digits.
     */
    public static function isForeignPhone(string $stored): bool
    {
        return preg_match('/^(?!961)[1-9]\d{8,14}$/', $stored) === 1;
    }

    /**
     * International format without "+", for wa.me links: 03123456 -> 9613123456.
     * Foreign numbers are already in that format.
     */
    public static function toInternationalPhone(string $phone): string
    {
        $phone = self::normalizePhone($phone);

        return self::isForeignPhone($phone) ? $phone : '961'.ltrim($phone, '0');
    }

    /**
     * People for x-picker: name, with the phone under it.
     *
     * @param  iterable<self>  $users
     * @return list<array{value: int, label: string, detail: string}>
     */
    public static function pickerItems(iterable $users): array
    {
        return array_values(collect($users)->map(fn (self $user): array => [
            'value' => $user->id, 'label' => $user->name, 'detail' => "\u{2066}".self::displayPhone($user->phone)."\u{2069}",
        ])->all());
    }

    /**
     * Grouped for reading: "03123456" -> "03 123 456", "96551234567" -> "+965 5123 4567".
     * Other Lebanese lengths are shown as stored.
     */
    public static function displayPhone(string $phone): string
    {
        if (! self::isForeignPhone($phone)) {
            return preg_match('/^(\d{2})(\d{3})(\d{3})$/', $phone, $m) === 1 ? "{$m[1]} {$m[2]} {$m[3]}" : $phone;
        }

        // Country codes are 1 digit (1, 7), 2 digits (listed) or else 3.
        preg_match('/^([17]|2[07]|3[0-469]|4[013-9]|5[1-8]|6[0-6]|8[1246]|9[0-58]|\d{3})(\d+)$/', $phone, $m);
        [, $code, $number] = $m;

        $sizes = match (true) {
            $code === '33' && strlen($number) === 9 => [1, 2, 2, 2, 2],
            strlen($number) === 10 => [3, 3, 4],
            strlen($number) === 9 => [2, 3, 4],
            strlen($number) === 8 => [4, 4],
            strlen($number) === 7 => [3, 4],
            default => array_map(strlen(...), str_split($number, 4)),
        };

        $groups = ['+'.$code];
        foreach ($sizes as $size) {
            $groups[] = substr($number, 0, $size);
            $number = substr($number, $size);
        }

        return implode(' ', $groups);
    }

    /**
     * What a form shows when editing a stored phone: a foreign number needs its "+" so that
     * saving reads it as foreign again; Lebanese numbers are shown as stored.
     */
    public static function editablePhone(string $stored): string
    {
        return self::isForeignPhone($stored) ? self::displayPhone($stored) : $stored;
    }

    /**
     * Only digits and common phone punctuation: a login like this is a phone number, not a username.
     * Pass it through cleanLogin() first.
     */
    public static function looksLikePhone(string $login): bool
    {
        return preg_match('/^[0-9\s+\-().]+$/u', $login) === 1;
    }

    /**
     * Latin digits, trimmed, without the invisible direction marks that come along when a number
     * is copied from WhatsApp or from Arabic text.
     */
    public static function cleanLogin(string $login): string
    {
        $login = self::toLatinDigits($login);

        return trim(preg_replace('/\p{Cf}+/u', '', $login) ?? $login);
    }

    public function whatsappPhone(): string
    {
        return self::toInternationalPhone($this->phone);
    }

    /**
     * A free username built from a phone: "client03123456", then "client03123456-2", ...
     * A building keeper's starts with "keeper", a tenant's with "tenant", an owners' union responsible's with "responsible". (Accounts made before clients were called clients keep
     * their "owner…" usernames.)
     * It starts with letters so login never mistakes it for a phone number.
     */
    public static function uniqueUsernameFromPhone(string $phone, ?int $ignoreId = null, string $prefix = 'client'): string
    {
        $base = $prefix.self::normalizePhone($phone);
        $username = $base;

        for ($i = 2; static::where('username', $username)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists(); $i++) {
            $username = $base.'-'.$i;
        }

        return $username;
    }

    /**
     * The account for a client who is being added: the one this phone already has as an owners' union responsible
     * (one person, one account: it becomes a client's and keeps its buildings and password), else a new one.
     */
    public static function forNewClient(string $phone): self
    {
        return static::where('phone', self::normalizePhone($phone))->where('role', Role::UnionResponsible)->first() ?? new static;
    }

    /**
     * Find the user for a login identifier: a phone number OR a username.
     */
    public static function findForLogin(string $login): ?self
    {
        $login = self::cleanLogin($login);

        if (self::looksLikePhone($login)) {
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

    public function isClient(): bool
    {
        return $this->role === Role::Client;
    }

    public function isConcierge(): bool
    {
        return $this->role === Role::Concierge;
    }

    public function isTenant(): bool
    {
        return $this->role === Role::Tenant;
    }

    /** An owners' union responsible who is not a client. For what someone is responsible for: responsibleBuildings(). */
    public function isUnionResponsible(): bool
    {
        return $this->role === Role::UnionResponsible;
    }

    /** The accounts that can be a building's contact (which ones are, is on the building). */
    public function canBeBuildingContact(): bool
    {
        return $this->isConcierge() || $this->isClient() || $this->isUnionResponsible();
    }

    /** Admins: whether this type of notification is on (all are, until turned off in Settings). */
    public function wantsAlert(AdminAlert $alert): bool
    {
        return ! in_array($alert->value, $this->muted_alerts ?? [], true);
    }

    /** The name of the notification routes of this user's side of the app: "index", "open"... */
    public function notificationRoute(string $name): string
    {
        return ($this->isAdmin() ? 'admin' : 'client').'.notifications.'.$name;
    }

    /** Unread notifications, counted once per request (the bell shows in two places). */
    public function unreadCount(): int
    {
        return once(fn (): int => $this->unreadNotifications()->count());
    }

    /**
     * Concierge or responsible of at least one building: may open the building contact pages.
     */
    public function isBuildingContact(): bool
    {
        return $this->canBeBuildingContact() && Property::query()->contactFor($this)->exists();
    }

    /**
     * Where this user lands after login.
     */
    public function homePath(): string
    {
        return $this->role->homePath();
    }

    /**
     * Properties this client owns (units and standalone properties; a client can have several).
     *
     * @return HasMany<Property, $this>
     */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'owner_id');
    }

    /**
     * Buildings this user is the owners' union responsible of, whatever their account.
     *
     * @return HasMany<Property, $this>
     */
    public function responsibleBuildings(): HasMany
    {
        return $this->hasMany(Property::class, 'union_responsible_id');
    }

    /**
     * A tenant's leases (each renewal is a lease of its own).
     *
     * @return HasMany<Lease, $this>
     */
    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class, 'tenant_id');
    }

    /**
     * Maintenance requests this user sent.
     *
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class, 'requester_id');
    }

    /**
     * Services for this client that are not for one of their properties.
     *
     * @return HasMany<Service, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class, 'client_id');
    }

    /**
     * @return HasOne<Contract, $this>
     */
    public function contract(): HasOne
    {
        return $this->hasOne(Contract::class, 'client_id');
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
