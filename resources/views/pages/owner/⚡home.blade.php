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

<section class="mx-auto w-full max-w-xl space-y-6">
    <flux:heading size="xl" level="1">{{ __('My apartments') }}</flux:heading>

    @if ($this->apartments->isEmpty())
        <flux:text>{{ __('No apartments are linked to your account yet.') }}</flux:text>
    @else
        <ul class="space-y-3">
            @foreach ($this->apartments as $apt)
                @php($balance = $apt->balanceCents())
                <li wire:key="apartment-{{ $apt->id }}">
                    <a href="{{ route('owner.apartments.show', $apt) }}" wire:navigate
                       class="flex items-center gap-3 overflow-hidden rounded-xl border border-zinc-200 bg-white p-2 pe-3 transition active:scale-[0.98] active:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent dark:border-zinc-700 dark:bg-zinc-900 dark:active:bg-zinc-800">
                        <x-building-photo :building="$apt->building" class="size-20 shrink-0 rounded-lg" />
                        <div class="min-w-0 flex-1">
                            {{-- dir="auto": a clamped name is cut at its own end, whatever the page direction. --}}
                            <div dir="auto" class="line-clamp-2 leading-snug font-medium wrap-anywhere rtl:text-right">{{ $apt->building->name }}</div>
                            <flux:text size="sm" class="wrap-anywhere">{{ __('Apartment') }} <bdi>{{ $apt->number }}</bdi></flux:text>
                        </div>
                        <div class="shrink-0 text-end">
                            <flux:text size="sm">{{ $balance < 0 ? __('Credit') : __('Balance') }}</flux:text>
                            <div @class(['font-semibold tabular-nums', 'text-green-700 dark:text-green-400' => $balance < 0])><bdi dir="ltr">{{ Money::format(abs($balance)) }}</bdi></div>
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    <section class="space-y-3">
        <flux:heading size="lg" level="2">{{ __('Announcements') }}</flux:heading>

        @if ($this->announcements->isEmpty())
            <flux:text>{{ __('Nothing here yet.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->announcements as $announcement)
                    <li wire:key="announcement-{{ $announcement->id }}">
                        <a href="{{ route('owner.announcements.show', $announcement) }}" wire:navigate
                           class="flex min-h-14 items-center gap-3 px-4 py-3 active:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:active:bg-zinc-800">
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
