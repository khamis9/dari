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

<section class="space-y-8">
    <x-greeting />

    <section class="space-y-4">
        <x-section-heading icon="building-office-2" :title="__('Buildings')">
            <flux:button variant="primary" icon="plus" :href="route('admin.buildings.create')" wire:navigate>
                {{ __('Add building') }}
            </flux:button>
        </x-section-heading>

        @if ($this->buildings->isEmpty())
            <x-empty-state icon="building-office-2">{{ __('No buildings yet.') }}</x-empty-state>
        @else
            {{-- Zawaya's photo cards: 4:3 photo on top, the name underneath. --}}
            <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                @foreach ($this->buildings as $building)
                    <a href="{{ route('admin.buildings.show', $building) }}" wire:navigate wire:key="building-{{ $building->id }}"
                       class="group flex min-w-0 flex-col overflow-hidden rounded-xl border bg-card shadow-soft transition-[box-shadow,translate] duration-200 ease-out hover:shadow-raised focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45 motion-safe:hover:-translate-y-0.5">
                        <div class="aspect-[4/3] overflow-hidden bg-muted">
                            <x-building-photo :building="$building" class="size-full transition-transform duration-500 ease-out motion-safe:group-hover:scale-[1.03]" />
                        </div>
                        <div class="p-3.5">
                            <div dir="auto" class="line-clamp-2 text-[0.9375rem] leading-snug font-medium text-foreground wrap-anywhere ltr:text-left rtl:text-right" title="{{ $building->name }}">{{ $building->name }}</div>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
</section>
