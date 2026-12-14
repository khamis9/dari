<?php

namespace App\Notifications\Admin;

use App\Enums\AdminAlert;
use App\Enums\Role;
use App\Models\Property;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\Locales;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * A notification to the admins: every active admin except the one who did the action, unless that admin
 * turned its type off. Saved, rendered and pushed like any other (AppNotification), in each admin's language.
 */
abstract class AdminNotification extends AppNotification
{
    abstract public function alert(): AdminAlert;

    public function kind(): string
    {
        return $this->alert()->value;
    }

    /** Send it to whoever should hear about it. Call after the change was saved. */
    public function toAdmins(): void
    {
        User::query()
            ->where('role', Role::Admin->value)
            ->whereNull('deactivated_at')
            // The logged-in user is whoever did it; scheduled commands have none.
            ->when(Auth::id(), fn ($query, $actor) => $query->whereKeyNot($actor))
            ->get()
            ->filter(fn (User $admin): bool => $admin->wantsAlert($this->alert()))
            // A copy each: the notification gets its own id per receiver.
            ->each(fn (User $admin) => $admin->notify(clone $this));
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        // Asked again when the queue sends it: the admin may have been deactivated or switched it off since.
        return $notifiable->isAdmin() && ! $notifiable->isDeactivated() && $notifiable->wantsAlert($this->alert());
    }

    protected function pushTitle(): string
    {
        return $this->alert()->tag();
    }

    protected function openRoute(): string
    {
        return 'admin.notifications.open';
    }

    /**
     * A property as named in these texts, from propertyParams(). In Arabic an invisible left-to-right mark
     * keeps a unit number like "3B" from reading "B3".
     *
     * @param  array<string, mixed>  $saved
     */
    protected static function place(array $saved): string
    {
        if (Locales::dir() === 'rtl' && ($saved['kind'] ?? null) !== 'named') {
            $saved['name'] = "\u{200E}".($saved['name'] ?? '');
        }

        return self::propertyLabel($saved);
    }

    /** "5 January 2027", in the current language (Lebanese month names in Arabic). */
    protected static function date(string $date): string
    {
        return Carbon::parse($date)->settings(['locale' => Locales::dateLocale(app()->getLocale())])->translatedFormat('j F Y');
    }

    protected static function buildingName(Property $property): ?string
    {
        return $property->isUnit() ? $property->building?->name : null;
    }
}
