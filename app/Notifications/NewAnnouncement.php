<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * A new announcement, for every owner with an apartment in its building, or for the one owner of a
 * personal announcement. The text is its title; the phone notification shows its first photo.
 */
class NewAnnouncement extends OwnerNotification
{
    public function __construct(public Announcement $announcement) {}

    public static function sendFor(Announcement $announcement): void
    {
        $owners = User::query()
            ->where('role', Role::Owner)
            ->when(
                $announcement->isPersonal(),
                fn ($query) => $query->whereKey($announcement->owner_id),
                fn ($query) => $query->whereHas('apartments', fn ($q) => $q->where('building_id', $announcement->building_id)),
            )
            ->get();

        Notification::send($owners, new self($announcement));
    }

    /** The announcement is being deleted: its notifications go too. */
    public static function forgetFor(Announcement $announcement): void
    {
        static::forgetAbout('announcement_id', $announcement->id);
    }

    public function kind(): string
    {
        return 'announcement';
    }

    public function params(): array
    {
        return ['title' => $this->announcement->title];
    }

    public static function render(array $params): string
    {
        return (string) ($params['title'] ?? '');
    }

    protected function pushTitle(): string
    {
        return __('notification-texts.announcement_title');
    }

    public function url(): string
    {
        return route('owner.announcements.show', $this->announcement, false);
    }

    protected function image(User $notifiable): ?string
    {
        $photo = $this->announcement->firstPhoto();

        return $photo ? URL::temporarySignedRoute('announcement-photos.push', now()->addDays(7), ['photo' => $photo, 'user' => $notifiable], absolute: false) : null;
    }

    protected function subject(): array
    {
        return ['announcement_id' => $this->announcement->id];
    }

    protected function building(): ?string
    {
        return $this->announcement->building?->name;
    }
}
