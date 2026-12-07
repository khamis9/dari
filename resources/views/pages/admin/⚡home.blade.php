<?php

use App\Models\Building;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Buildings')] class extends Component {
    #[Computed]
    public function buildings()
    {
        return Building::orderBy('name')->get();
    }
}; ?>

<section class="mx-auto w-full max-w-3xl space-y-6">
    <x-greeting />

    <x-section-heading icon="building-office-2" :title="__('Buildings')">
        <flux:button variant="primary" icon="plus" :href="route('admin.buildings.create')" wire:navigate>
            {{ __('Add building') }}
        </flux:button>
    </x-section-heading>

    @if ($this->buildings->isEmpty())
        <x-empty-state icon="building-office-2">{{ __('No buildings yet.') }}</x-empty-state>
    @else
        <div class="grid grid-cols-2 gap-3 sm:gap-4">
            @foreach ($this->buildings as $building)
                <a href="{{ route('admin.buildings.show', $building) }}" wire:navigate wire:key="building-{{ $building->id }}"
                   class="pressable group relative isolate flex aspect-[4/5] min-w-0 flex-col sm:aspect-[4/3] justify-end overflow-hidden rounded-2xl bg-brand-900 shadow-soft">
                    <x-building-photo :building="$building" class="absolute inset-0 -z-10 size-full transition-transform duration-500 ease-out group-hover:scale-[1.04]" />
                    {{-- Gradient so the name stays readable on any photo. --}}
                    <div class="absolute inset-0 -z-10 bg-linear-to-t from-brand-950/90 via-brand-950/35 via-45% to-transparent" aria-hidden="true"></div>
                    <div class="p-3">
                        <div dir="auto" class="line-clamp-3 text-[0.9375rem] leading-snug font-semibold text-white wrap-anywhere ltr:text-left rtl:text-right" title="{{ $building->name }}">{{ $building->name }}</div>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</section>
