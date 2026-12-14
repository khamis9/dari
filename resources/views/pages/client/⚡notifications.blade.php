<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Notifications')] class extends Component {
    /** The user's own notifications, newest first. */
    #[Computed]
    public function notifications()
    {
        return Auth::user()->notifications()->latest()->limit(100)->get();
    }

    #[Computed]
    public function unreadCount(): int
    {
        return Auth::user()->unreadNotifications()->count();
    }

    public function markAllAsRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
        // The admin's bell is in the layout, which this component does not redraw.
        $this->dispatch('notifications-read');

        unset($this->notifications, $this->unreadCount);
    }
}; ?>

<div class="leading-[normal]">
    {{-- The screen's action sits on the end side of the top bar, like "Edit" on other detail screens. --}}
    <x-top-bar :back="auth()->user()->homePath()" :back-label="match (true) { auth()->user()->isAdmin() => __('Properties'), auth()->user()->isClient() => __('My properties'), default => __('Home') }" class="lg:hidden">
        @if ($this->unreadCount > 0)
            <x-button variant="link" size="sm" icon="check" wire:click="markAllAsRead" class="px-3" data-test="mark-all-read">{{ __('Mark all as read') }}</x-button>
        @endif
    </x-top-bar>

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="__('Notifications')" class="lg:hidden" />
        <x-page-header :title="__('Notifications')" class="max-lg:hidden"
                       :description="$this->unreadCount > 0 ? trans_choice(':count unread notification|:count unread notifications', $this->unreadCount) : null">
            @if ($this->unreadCount > 0)
                <x-button size="sm" icon="check" wire:click="markAllAsRead" data-test="mark-all-read-desktop">{{ __('Mark all as read') }}</x-button>
            @endif
        </x-page-header>

        @if ($this->notifications->isEmpty())
            <x-empty-state icon="bell">{{ __('No notifications yet.') }}</x-empty-state>
        @else
            {{-- Desktop: a table; unread rows bold with a gold dot. --}}
            <x-data-table :search="__('Search notifications')" :label="__('Notifications')" class="max-lg:hidden">
                <x-slot:head>
                    <x-th key="type">{{ __('Type') }}</x-th>
                    <x-th>{{ __('Notification') }}</x-th>
                    <x-th key="building">{{ __('Building') }}</x-th>
                    <x-th key="date" end>{{ __('Date') }}</x-th>
                </x-slot:head>
                @foreach ($this->notifications as $notification)
                    @php
                        $unread = $notification->read_at === null;
                        $alert = auth()->user()->isAdmin() ? \App\Enums\AdminAlert::tryFrom((string) ($notification->data['kind'] ?? '')) : null;
                        [$icon, $label] = $alert ? [$alert->icon(), $alert->tag()] : match ($notification->data['kind'] ?? null) {
                            'announcement' => ['megaphone', __('Announcement')],
                            'expense' => ['receipt', __('Expense')],
                            'renewal' => ['note', __('Contract')],
                            'rent' => ['cash', __('Rent')],
                            'lease' => ['key', __('Lease')],
                            'maintenance' => ['wrench', __('Maintenance')],
                            default => ['clock', __('Balance')],
                        };
                        $text = \App\Notifications\AppNotification::textFor($notification);
                        $building = $notification->data['building'] ?? null;
                        $when = $notification->created_at->timezone('Asia/Beirut');
                    @endphp
                    <x-tr wire:key="notification-row-{{ $notification->id }}" :href="route(auth()->user()->notificationRoute('open'), $notification->id)" :navigate="false"
                          data-unread="{{ $unread ? 'true' : 'false' }}"
                          :search="implode(' ', [$label, $text, $building, $when->translatedFormat('j F')])"
                          :sort="['type' => $label, 'building' => $building, 'date' => $notification->created_at->getTimestamp()]">
                        <td class="whitespace-nowrap">
                            <span class="flex items-center gap-2.5">
                                <span @class(['size-2 shrink-0 rounded-full', 'bg-gold' => $unread]) aria-hidden="true"></span>
                                <span @class(['flex size-8 shrink-0 items-center justify-center rounded-[10px]', 'bg-gold-tint text-gold-text' => $unread, 'bg-segment text-muted' => ! $unread]) aria-hidden="true">
                                    <x-icon :name="$icon" :size="16" />
                                </span>
                                <span @class(['font-semibold text-fg' => $unread, 'text-fg-2' => ! $unread])>{{ $label }}</span>
                                @if ($unread)
                                    <span class="sr-only">{{ __('Unread') }}</span>
                                @endif
                            </span>
                        </td>
                        <td dir="auto" class="max-w-[36rem]">
                            <a href="{{ route(auth()->user()->notificationRoute('open'), $notification->id) }}" @class(['rounded-md hover:underline', 'font-bold text-fg' => $unread, 'text-fg-2' => ! $unread])>{{ $text }}</a>
                        </td>
                        <td class="text-fg-2">@if (filled($building))<bdi>{{ $building }}</bdi>@endif</td>
                        <td class="text-end whitespace-nowrap text-muted"><time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $when->translatedFormat('j M · H:i') }}</time></td>
                    </x-tr>
                @endforeach
            </x-data-table>

            <ul class="flex flex-col gap-2.5 lg:hidden" role="list">
                @foreach ($this->notifications as $notification)
                    @php
                        $unread = $notification->read_at === null;
                        $kind = $notification->data['kind'] ?? null;
                        $alert = auth()->user()->isAdmin() ? \App\Enums\AdminAlert::tryFrom((string) $kind) : null;
                        [$icon, $label] = $alert ? [$alert->icon(), $alert->tag()] : match ($kind) {
                            'announcement' => ['megaphone', __('Announcement')],
                            'expense' => ['receipt', __('Expense')],
                            'renewal' => ['note', __('Contract')],
                            'rent' => ['cash', __('Rent')],
                            'lease' => ['key', __('Lease')],
                            'maintenance' => ['wrench', __('Maintenance')],
                            default => ['clock', __('Balance')],
                        };
                    @endphp
                    <li wire:key="notification-{{ $notification->id }}">
                        {{-- A plain link: the open route marks it read, then redirects to the page it is about. --}}
                        <a href="{{ route(auth()->user()->notificationRoute('open'), $notification->id) }}" data-unread="{{ $unread ? 'true' : 'false' }}"
                           @class([
                               'pressable flex items-start gap-3 rounded-[18px] p-4',
                               'bg-surface shadow-card ring-1 ring-gold' => $unread,
                               'bg-surface/60 shadow-hairline' => ! $unread,
                           ])>
                            <span @class([
                                'flex size-11 shrink-0 items-center justify-center rounded-[13px]',
                                'bg-gold-tint text-gold-text' => $unread,
                                'bg-segment text-muted' => ! $unread,
                            ]) aria-hidden="true">
                                <x-icon :name="$icon" />
                            </span>

                            <div class="min-w-0 flex-1">
                                <p class="flex items-center gap-2 text-[12.5px] text-muted">
                                    <span @class(['font-semibold text-fg' => $unread])>{{ $label }}</span>
                                    <span aria-hidden="true">·</span>
                                    <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->timezone('Asia/Beirut')->translatedFormat('j F · H:i') }}</time>
                                </p>
                                <p dir="auto" @class([
                                    'mt-1 text-[15px] leading-[1.5] wrap-anywhere',
                                    'font-bold text-fg' => $unread,
                                    'font-medium text-fg-2' => ! $unread,
                                ])>{{ \App\Notifications\AppNotification::textFor($notification) }}</p>
                                @if (filled($notification->data['building'] ?? null))
                                    <p class="mt-1 truncate text-[12.5px] text-muted"><bdi>{{ $notification->data['building'] }}</bdi></p>
                                @endif
                            </div>

                            @if ($unread)
                                <span class="mt-1.5 size-2.5 shrink-0 rounded-full bg-gold ring-2 ring-gold/30" aria-hidden="true"></span>
                                <span class="sr-only">{{ __('Unread') }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
