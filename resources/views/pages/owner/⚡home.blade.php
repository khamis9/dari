<?php

use App\Models\Announcement;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My apartments')] class extends Component {
    #[Computed]
    public function apartments()
    {
        return Auth::user()->apartments()
            ->with('building:id,name,photo_path')
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->orderBy('building_id')->orderBy('number')
            ->get();
    }

    /** Latest announcements from the buildings where this owner has an apartment. */
    #[Computed]
    public function announcements()
    {
        return Announcement::query()
            ->whereIn('building_id', Auth::user()->apartments()->select('building_id'))
            ->with('building:id,name')
            ->orderByDesc('announcement_date')->orderByDesc('id')
            ->limit(10)
            ->get();
    }
}; ?>

<section class="mx-auto w-full max-w-xl space-y-8">
    <x-greeting />

    <section class="space-y-3">
        <x-section-heading icon="home" :title="__('My apartments')" />

        @if ($this->apartments->isEmpty())
            <x-empty-state icon="home">{{ __('No apartments are linked to your account yet.') }}</x-empty-state>
        @else
            <ul class="space-y-3">
                @foreach ($this->apartments as $apt)
                    @php($balance = $apt->balanceCents())
                    <li wire:key="apartment-{{ $apt->id }}">
                        <a href="{{ route('owner.apartments.show', $apt) }}" wire:navigate
                           class="pressable surface-card flex items-stretch overflow-hidden">
                            <x-building-photo :building="$apt->building" class="w-24 shrink-0 self-stretch" />
                            <div class="flex min-w-0 flex-1 flex-col justify-between gap-3 p-3">
                                <div class="min-w-0">
                                    {{-- dir="auto": a clamped name is cut at its own end, whatever the page direction. --}}
                                    <div dir="auto" class="line-clamp-2 leading-snug font-semibold wrap-anywhere ltr:text-left rtl:text-right">{{ $apt->building->name }}</div>
                                    <flux:text size="sm" class="wrap-anywhere">{{ __('Apartment') }} <bdi>{{ $apt->number }}</bdi></flux:text>
                                </div>
                                <x-balance :cents="$balance" size="md" @class([
                                    'flex items-center justify-between gap-2 rounded-xl px-3 py-2 [&>div:last-child]:text-xl',
                                    'bg-owes-soft' => $balance > 0,
                                    'bg-paid-soft' => $balance <= 0,
                                ]) />
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-3">
        <x-section-heading icon="megaphone" :title="__('Announcements')" />

        @if ($this->announcements->isEmpty())
            <x-empty-state icon="megaphone">{{ __('Nothing here yet.') }}</x-empty-state>
        @else
            <ul class="list-card">
                @foreach ($this->announcements as $announcement)
                    <li wire:key="announcement-{{ $announcement->id }}">
                        <a href="{{ route('owner.announcements.show', $announcement) }}" wire:navigate
                           class="pressable-row flex min-h-16 items-center gap-3 px-4 py-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700 dark:bg-amber-400/15 dark:text-amber-300" aria-hidden="true">
                                <flux:icon.megaphone variant="mini" class="size-[1.125rem]" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="font-medium wrap-anywhere"><bdi>{{ $announcement->title }}</bdi></div>
                                <flux:text size="sm" class="wrap-anywhere">
                                    {{ $announcement->announcement_date->translatedFormat('j M Y') }} · <bdi>{{ $announcement->building->name }}</bdi>
                                </flux:text>
                            </div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
