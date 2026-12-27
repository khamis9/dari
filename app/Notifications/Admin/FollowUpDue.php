<?php

namespace App\Notifications\Admin;

use App\Enums\AdminAlert;
use App\Enums\OptionList;
use App\Models\ServiceItem;
use App\Models\User;
use App\Support\Money;
use App\Support\Options;

/**
 * A follow-up payment (made by the company for a client) falls due: sent 7 days before its due date, then on
 * the due date when it is still not paid. Removed once it is paid.
 */
class FollowUpDue extends AdminNotification
{
    /** @param  bool  $now  its due date came (or passed), rather than coming soon */
    public function __construct(public ServiceItem $item, public bool $now) {}

    public static function sendFor(ServiceItem $item, bool $now): void
    {
        (new self($item, $now))->toAdmins();
    }

    public static function forgetFor(ServiceItem $item): void
    {
        static::forgetAbout('service_item_id', $item->id);
    }

    /** Paid, or its service cancelled, before the queue sent it. */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return parent::shouldSend($notifiable, $channel) && $this->item->isOpen() && $this->item->service->status->isActive();
    }

    public function alert(): AdminAlert
    {
        return AdminAlert::FollowUp;
    }

    public function params(): array
    {
        $service = $this->item->service;

        return [
            'now' => $this->now,
            'title' => $service->title,
            'subtype' => $service->subtype->value,
            'cents' => $this->item->expectedCents(),
            'property' => $service->property_id !== null ? self::propertyParams($service->property) : null,
            'client' => $service->property_id === null ? (string) $service->client?->name : null,
            'date' => $this->item->due_on->toDateString(),
        ];
    }

    public static function render(array $params): string
    {
        $title = filled($params['title'] ?? null) ? $params['title'] : (Options::find(OptionList::ServiceSubtype, (string) ($params['subtype'] ?? ''))?->label() ?? __('Service'));
        $cents = $params['cents'] ?? null;

        return __('notification-texts.'.(($params['now'] ?? false) ? 'admin_follow_up_now' : 'admin_follow_up_soon'), [
            'title' => $title,
            'place' => isset($params['property']) ? self::place((array) $params['property']) : (string) ($params['client'] ?? ''),
            'amount' => $cents === null ? '' : __('notification-texts.admin_follow_up_amount', ['amount' => Money::format((int) $cents)]),
            'date' => self::date((string) ($params['date'] ?? '')),
        ]);
    }

    public function url(): string
    {
        return route('admin.services.show', $this->item->service_id, false);
    }

    protected function subject(): array
    {
        return ['service_item_id' => $this->item->id];
    }

    protected function building(): ?string
    {
        return $this->item->service->property_id !== null ? self::buildingName($this->item->service->property) : null;
    }
}
