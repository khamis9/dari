@props(['building'])

@if ($building->photoUrl())
    <img src="{{ $building->photoUrl() }}" alt="{{ $building->name }}" {{ $attributes->class('object-cover') }}>
@else
    <div {{ $attributes->class('flex items-center justify-center bg-muted text-caramel-ink/70') }}>
        <flux:icon.building-office-2 variant="outline" class="size-10" />
    </div>
@endif
