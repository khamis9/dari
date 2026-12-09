<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Notifications')] class extends Component {
    /** The owner's own notifications, newest first. */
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

        unset($this->notifications, $this->unreadCount);
    }
}; ?>

<div class="leading-[normal]">
    {{-- The screen's action sits on the end side of the top bar, like "Edit" on other detail screens. --}}
    <x-top-bar :back="route('owner.home')" :back-label="__('My apartments')">
        @if ($this->unreadCount > 0)
            <x-button variant="link" size="sm" icon="check" wire:click="markAllAsRead" class="px-3" data-test="mark-all-read">{{ __('Mark all as read') }}</x-button>
        @endif
    </x-top-bar>

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="__('Notifications')" />

        @if ($this->notifications->isEmpty())
            <x-empty-state icon="bell">{{ __('No notifications yet.') }}</x-empty-state>
        @else
            <ul class="flex flex-col gap-2.5" role="list">
                @foreach ($this->notifications as $notification)
                    @php
                        $unread = $notification->read_at === null;
                        $kind = $notification->data['kind'] ?? null;
                        [$icon, $label] = match ($kind) {
                            'announcement' => ['megaphone', __('Announcement')],
                            'expense' => ['receipt', __('Expense')],
                            default => ['clock', __('Balance')],
                        };
                    @endphp
                    <li wire:key="notification-{{ $notification->id }}">
                        {{-- A plain link: the open route marks it read, then redirects to the page it is about. --}}
                        <a href="{{ route('owner.notifications.open', $notification->id) }}" data-unread="{{ $unread ? 'true' : 'false' }}"
                           @class([
                               'pressable flex items-start gap-3 rounded-[18px] p-4',
                               'bg-surface shadow-card ring-1 ring-yellow' => $unread,
                               'bg-surface/60 shadow-hairline' => ! $unread,
                           ])>
                            <span @class([
                                'flex size-11 shrink-0 items-center justify-center rounded-[13px]',
                                'bg-yellow-tint text-yellow-text' => $unread,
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
                                ])>{{ \App\Notifications\OwnerNotification::textFor($notification) }}</p>
                                @if (filled($notification->data['building'] ?? null))
                                    <p class="mt-1 truncate text-[12.5px] text-muted"><bdi>{{ $notification->data['building'] }}</bdi></p>
                                @endif
                            </div>

                            @if ($unread)
                                <span class="mt-1.5 size-2.5 shrink-0 rounded-full bg-yellow ring-2 ring-yellow/30" aria-hidden="true"></span>
                                <span class="sr-only">{{ __('Unread') }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
