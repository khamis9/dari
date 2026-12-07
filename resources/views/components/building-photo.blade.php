@props(['building'])

@if ($building->photoUrl())
    <img src="{{ $building->photoUrl() }}" alt="{{ $building->name }}" {{ $attributes->class('object-cover') }}>
@else
    <div {{ $attributes->class('flex items-center justify-center bg-linear-to-br from-brand-100 to-brand-200 text-brand-500 dark:from-brand-900 dark:to-brand-950 dark:text-brand-400') }}>
        <flux:icon.building-office-2 class="size-10" />
    </div>
@endif
