<?php

use App\Models\Apartment;
use App\Models\Building;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Building')] class extends Component {
    public Building $building;

    #[Computed]
    public function apartments()
    {
        return $this->building->apartments()->with('owner:id,name')->orderBy('floor')->orderBy('number')->get();
    }

    #[Computed]
    public function totalArea(): string
    {
        return Apartment::formatArea($this->apartments->sum(fn (Apartment $a) => (float) $a->area));
    }
}; ?>

<section class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex items-center justify-between gap-3">
        <flux:button variant="subtle" icon="chevron-left" class="-ms-3 rtl:[&_svg]:-scale-x-100" :href="route('admin.home')" wire:navigate>
            {{ __('Buildings') }}
        </flux:button>
        <flux:button icon="pencil-square" :href="route('admin.buildings.edit', $building)" wire:navigate>
            {{ __('Edit') }}
        </flux:button>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
        <x-building-photo :building="$building" class="aspect-video w-full" />
        <div class="space-y-2 p-4">
            <flux:heading size="xl" level="1" class="leading-tight wrap-anywhere">
                <bdi>{{ $building->name }}</bdi>
            </flux:heading>
            @if ($building->address)
                <flux:text class="flex items-start gap-1.5 wrap-anywhere">
                    <flux:icon.map-pin variant="micro" class="mt-0.5 shrink-0" />
                    <span class="min-w-0 flex-1"><bdi>{{ $building->address }}</bdi></span>
                </flux:text>
            @endif
            @if ($building->notes)
                <flux:text class="pt-1 whitespace-pre-line wrap-anywhere" dir="auto">{{ $building->notes }}</flux:text>
            @endif
        </div>
    </div>

    <section class="space-y-3">
        <div class="flex items-center justify-between gap-3">
            <div>
                <flux:heading size="lg" level="2">{{ __('Apartments') }}</flux:heading>
                @if ($this->apartments->isNotEmpty())
                    <flux:text>{{ __('Total area: :area m²', ['area' => $this->totalArea]) }}</flux:text>
                @endif
            </div>
            <flux:button icon="plus" :href="route('admin.apartments.create', $building)" wire:navigate>
                {{ __('Add apartment') }}
            </flux:button>
        </div>

        @if ($this->apartments->isEmpty())
            <flux:text>{{ __('Nothing here yet.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->apartments as $apt)
                    <li wire:key="apartment-{{ $apt->id }}">
                        <a href="{{ route('admin.apartments.edit', $apt) }}" wire:navigate
                           class="flex min-h-14 items-center gap-3 px-4 py-3 active:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:active:bg-zinc-800">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium wrap-anywhere"><bdi>{{ $apt->number }}</bdi></div>
                                <flux:text size="sm" class="wrap-anywhere">
                                    @if ($apt->floor !== null){{ __('Floor :floor', ['floor' => $apt->floor]) }} · @endif{{ __(':area m²', ['area' => \App\Models\Apartment::formatArea($apt->area)]) }}
                                </flux:text>
                                <flux:text size="sm" class="wrap-anywhere">
                                    <bdi>{{ $apt->owner?->name ?? __('No owner') }}</bdi>
                                </flux:text>
                            </div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @foreach ([__('Expenses'), __('Payments'), __('Announcements')] as $section)
        <section class="space-y-1">
            <flux:heading size="lg" level="2">{{ $section }}</flux:heading>
            <flux:text>{{ __('Nothing here yet.') }}</flux:text>
        </section>
    @endforeach
</section>
