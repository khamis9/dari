@props(['building'])

@if ($building->photoUrl())
    <img src="{{ $building->photoUrl() }}" alt="{{ $building->name }}" {{ $attributes->class('object-cover') }}>
@else
    <div {{ $attributes->class('flex items-center justify-center bg-zinc-100 text-zinc-400 dark:bg-zinc-800') }}>
        <flux:icon.building-office-2 class="size-10" />
    </div>
@endif
