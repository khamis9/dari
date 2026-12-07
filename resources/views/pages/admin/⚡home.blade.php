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
        <flux:button variant="primary" icon="plus" :href="route('admin.buildings.create')" wire:navigate>
            {{ __('Add building') }}
        </flux:button>
    </div>

    @if ($this->buildings->isEmpty())
        <flux:text class="py-8 text-center">{{ __('No buildings yet.') }}</flux:text>
    @else
        <div class="grid grid-cols-2 gap-3 sm:gap-4">
            @foreach ($this->buildings as $building)
                <a href="{{ route('admin.buildings.show', $building) }}" wire:navigate wire:key="building-{{ $building->id }}"
                   class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white transition active:scale-[0.98] active:bg-zinc-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent dark:border-zinc-700 dark:bg-zinc-900 dark:active:bg-zinc-800">
                    <x-building-photo :building="$building" class="aspect-[4/3] w-full" />
                    <div class="px-3 py-2.5">
                        <div class="line-clamp-2 text-[0.9375rem] leading-snug font-medium wrap-anywhere" title="{{ $building->name }}">
                            <bdi>{{ $building->name }}</bdi>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</section>
