{{--
    The property's photo, or a drawn placeholder (warm gradient and a building outline) when it has none.
    Two placeholder tones alternate by property so the grid does not look uniform.
    "hero": the placeholder's building stands at the end side, for the building and property pages.
--}}
@props(['property', 'variant' => 'card'])

@php($beige = $property->id % 2 === 1)

@if ($property->photoUrl())
    <img src="{{ $property->photoUrl() }}" alt="{{ $property->name }}" {{ $attributes->class('object-cover') }}>
@else
    <div {{ $attributes->class([
        'relative flex items-end justify-center overflow-hidden',
        'bg-[linear-gradient(160deg,#D9CBB3,#B9A588)] dark:bg-[linear-gradient(160deg,#3B352C,#29241D)]' => $beige,
        'bg-[linear-gradient(160deg,#C9C6BD,#A19D92)] dark:bg-[linear-gradient(160deg,#363532,#252422)]' => ! $beige,
    ]) }} role="img" aria-label="{{ $property->name }}">
        @if ($variant === 'hero')
            <svg aria-hidden="true" class="absolute end-6 bottom-0 stroke-white/55 dark:stroke-white/25" width="120" height="150" viewBox="0 0 96 120" fill="none" stroke-width="1.4"><rect x="18" y="14" width="60" height="106"/><path d="M28 26h10M58 26h10M28 42h10M58 42h10M28 58h10M58 58h10M28 74h10M58 74h10M28 90h10M58 90h10M42 120V102h12v18"/></svg>
        @elseif ($beige)
            <svg aria-hidden="true" class="h-auto w-[57%] max-w-24 stroke-white/70 dark:stroke-white/30" width="96" height="104" viewBox="0 0 96 104" fill="none" stroke-width="1.5"><rect x="18" y="14" width="60" height="90"/><path d="M28 26h10M58 26h10M28 42h10M58 42h10M28 58h10M58 58h10M28 74h10M58 74h10M42 104V86h12v18"/></svg>
        @else
            <svg aria-hidden="true" class="h-auto w-[57%] max-w-24 stroke-white/70 dark:stroke-white/30" width="96" height="88" viewBox="0 0 96 88" fill="none" stroke-width="1.5"><rect x="10" y="10" width="76" height="78"/><path d="M20 22h12M42 22h12M64 22h12M20 38h12M42 38h12M64 38h12M20 54h12M64 54h12M40 88V64h16v24"/></svg>
        @endif
    </div>
@endif
