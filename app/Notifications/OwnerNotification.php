<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Locales;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A notification for an owner (the admin never receives any): saved for the bell and the
 * notifications page, and pushed to each device the owner turned notifications on for.
 * Queued; Laravel renders it in the owner's language (User::preferredLocale()).
 */
abstract class OwnerNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** A notification whose announcement or expense was deleted before it went out is dropped. */
    public bool $deleteWhenMissingModels = true;

    /** What it is about: announcement, expense or balance. Picks the icon and label in the list. */
    abstract public function kind(): string;

    /** The notification's text, in the current (the owner's) language. */
    abstract public function text(): string;

    /** Title of the phone notification, in the current language. */
    abstract protected function pushTitle(): string;

    /** Relative URL of the page it opens. */
    abstract public function url(): string;

    /** Building name shown under the text, when it is about one building. */
    protected function building(): ?string
    {
        return null;
    }

    public static function pushIsConfigured(): bool
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key'));
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        $channels = ['database'];

        if (self::pushIsConfigured() && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $notifiable->isOwner();
    }

    /**
     * Stored in the notifications table. The text is kept as sent, in the owner's language.
     *
     * @return array<string, string>
     */
    public function toArray(User $notifiable): array
    {
        return array_filter([
            'kind' => $this->kind(),
            'text' => $this->text(),
            'url' => $this->url(),
            'building' => $this->building(),
        ], fn (?string $value): bool => $value !== null);
    }

    public function toWebPush(User $notifiable): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->pushTitle())
            ->body($this->text())
            // The brand mark; the badge (Android status bar) only uses the white mark's shape.
            ->icon('/brand/luc-mark.png')
            ->badge('/brand/luc-mark-white.png')
            ->lang(app()->getLocale())
            ->dir(Locales::dir())
            ->tag((string) $this->id)
            // Tapping it marks it read, then opens the related page.
            ->data(['url' => route('owner.notifications.open', (string) $this->id, false)]);
    }
}
