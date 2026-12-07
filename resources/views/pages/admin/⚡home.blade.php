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

<section class="mx-auto w-full max-w-3xl space-y-4">
    <div class="flex items-center justify-between gap-3">
        <flux:heading size="xl" level="1">{{ __('Buildings') }}</flux:heading>
        <flux:button variant="primary" icon="plus" class="h-11" :href="route('admin.buildings.create')" wire:navigate>
            {{ __('Add building') }}
        </flux:button>
    </div>

    @if ($this->buildings->isEmpty())
        <flux:text>{{ __('No buildings yet.') }}</flux:text>
    @else
        <div class="grid grid-cols-2 gap-3 sm:gap-4">
            @foreach ($this->buildings as $building)
                <a href="{{ route('admin.buildings.show', $building) }}" wire:navigate wire:key="building-{{ $building->id }}"
                   class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                    <x-building-photo :building="$building" class="aspect-square w-full" />
                    <div class="p-3 font-medium">{{ $building->name }}</div>
                </a>
            @endforeach
        </div>
    @endif
</section>
