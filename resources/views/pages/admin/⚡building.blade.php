<?php

use App\Models\Building;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Building')] class extends Component {
    public Building $building;
}; ?>

<section class="mx-auto w-full max-w-3xl space-y-6">
    <flux:button variant="subtle" icon="chevron-left" class="rtl:[&_svg]:-scale-x-100" :href="route('admin.home')" wire:navigate>
        {{ __('Buildings') }}
    </flux:button>

    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
        <x-building-photo :building="$building" class="aspect-video w-full" />
        <div class="space-y-3 p-4">
            <div class="flex items-start justify-between gap-3">
                <flux:heading size="xl" level="1">{{ $building->name }}</flux:heading>
                <flux:button icon="pencil-square" class="h-11" :href="route('admin.buildings.edit', $building)" wire:navigate>
                    {{ __('Edit') }}
                </flux:button>
            </div>
            @if ($building->address)
                <flux:text>{{ $building->address }}</flux:text>
            @endif
            @if ($building->notes)
                <flux:text class="whitespace-pre-line">{{ $building->notes }}</flux:text>
            @endif
        </div>
    </div>

    @foreach ([__('Apartments'), __('Expenses'), __('Payments'), __('Announcements')] as $section)
        <section class="space-y-2">
            <flux:heading size="lg" level="2">{{ $section }}</flux:heading>
            <flux:text>{{ __('Nothing here yet.') }}</flux:text>
        </section>
    @endforeach
</section>
