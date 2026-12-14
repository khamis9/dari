<?php

namespace App\Notifications;

use App\Enums\PropertyType;
use App\Models\Property;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * An in-app notification: saved for the bell and the notifications page, and pushed to each device the
 * receiver turned notifications on for. Queued. Sent to clients, tenants and concierges; the admins' ones
 * extend Admin\AdminNotification.
 *
 * The saved notification holds a kind and parameters, never finished text: the list renders it
 * when it is shown, in the language the viewer has then (textFor), so switching language translates
 * the whole list. The phone push is rendered when sent, always in the receiver's saved language
 * (User::preferredLocale()), never the sender's or the app's.
 */
abstract class AppNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** A notification whose announcement or expense was deleted before it went out is dropped. */
    public bool $deleteWhenMissingModels = true;

    /** What it is about: announcement, expense, balance, renewal, rent, lease or maintenance. Picks the icon and label in the list. */
    abstract public function kind(): string;

    /**
     * What the text needs (amounts in cents, titles, property names): scalars and arrays only,
     * as it is saved as JSON.
     *
     * @return array<string, mixed>
     */
    abstract public function params(): array;

    /**
     * The text for these saved parameters, in the current language.
     *
     * @param  array<string, mixed>  $params
     */
    abstract public static function render(array $params): string;

    /** Title of the phone notification, in the current language. */
    abstract protected function pushTitle(): string;

    /** Relative URL of the page it opens. */
    abstract public function url(): string;

    /** The route a tap on the phone notification goes through. */
    protected function openRoute(): string
    {
        return 'client.notifications.open';
    }

    /** Building name shown under the text, when it is about one building. */
    protected function building(): ?string
    {
        return null;
    }

    /** A picture for the phone notification (platforms without pictures ignore it). */
    protected function image(User $notifiable): ?string
    {
        return null;
    }

    /**
     * Ids of the records it is about (stored with it), so deleting the record deletes it too.
     *
     * @return array<string, int>
     */
    protected function subject(): array
    {
        return [];
    }

    /**
     * Delete the saved notifications of this type about one record (e.g. a deleted announcement):
     * they would open a page that no longer exists.
     */
    protected static function forgetAbout(string $key, int $id): void
    {
        DatabaseNotification::query()
            ->where('type', static::class)
            ->where('data->'.$key, $id)
            ->delete();
    }

    /**
     * How a notification names a property, from what it saved: "apartment 3B", "commercial unit 2",
     * or a standalone property's name. Saved before properties: a unit number, so an apartment.
     *
     * @param  array<string, mixed>  $saved  ['name' => ..., 'kind' => 'apartment'|'commercial'|'named']
     */
    public static function propertyLabel(array $saved): string
    {
        $name = (string) ($saved['name'] ?? '');

        return match ($saved['kind'] ?? 'apartment') {
            'named' => $name,
            'commercial' => __('notification-texts.commercial_unit', ['name' => $name]),
            default => __('notification-texts.apartment', ['name' => $name]),
        };
    }

    /**
     * What propertyLabel() needs, saved with the notification.
     *
     * @return array{name: string, kind: string}
     */
    protected static function propertyParams(Property $property): array
    {
        return [
            'name' => $property->name,
            'kind' => match (true) {
                ! $property->isUnit() => 'named',
                $property->type === PropertyType::Commercial => 'commercial',
                default => 'apartment',
            },
        ];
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
        return ! $notifiable->isAdmin();
    }

    /**
     * The text of a saved notification, in the current language. Notifications saved before parameters
     * were stored (and not converted) fall back to the text they were saved with.
     */
    public static function textFor(DatabaseNotification $notification): string
    {
        $class = $notification->type;
        $params = $notification->data['params'] ?? null;

        if (is_array($params) && is_subclass_of($class, self::class)) {
            return $class::render($params);
        }

        return (string) ($notification->data['text'] ?? '');
    }

    /**
     * Stored in the notifications table: the kind and parameters, rendered later by textFor().
     *
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        return array_filter([
            'kind' => $this->kind(),
            'params' => $this->params(),
            'url' => $this->url(),
            'building' => $this->building(),
            ...$this->subject(),
        ], fn (mixed $value): bool => $value !== null);
    }

    public function toWebPush(User $notifiable): WebPushMessage
    {
        // Rendered now, in the receiver's language: whatever language the request or the queue worker is in.
        $locale = $notifiable->preferredLocale();

        return Locales::with($locale, fn (): WebPushMessage => $this->pushMessage($notifiable, $locale));
    }

    private function pushMessage(User $notifiable, string $locale): WebPushMessage
    {
        $message = (new WebPushMessage)
            // "Dari · New expense": the app name first, in the receiver's language.
            ->title(__('notification-texts.push_title', ['app' => __(config('app.name')), 'title' => $this->pushTitle()]))
            ->body(static::render($this->params()))
            // The app icon; the badge (Android status bar) only uses the white mark's shape.
            ->icon('/icons/icon-192.png')
            ->badge('/brand/dari/dari-mark-white.png')
            ->lang($locale)
            ->dir(Locales::dir($locale))
            ->tag((string) $this->id)
            // Tapping it marks it read, then opens the related page.
            ->data(['url' => route($this->openRoute(), (string) $this->id, false)]);

        if ($image = $this->image($notifiable)) {
            $message->image($image);
        }

        return $message;
    }
}
