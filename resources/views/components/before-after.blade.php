{{--
    Work that was fixed. Phones: one frame with a handle to drag between the two photos ("before" on
    the start side). Wider screens: the two side by side. With only one of them, just that photo.
--}}
@props(['before' => null, 'after' => null])

@php
    $label = 'pointer-events-none absolute top-3 rounded-full bg-black/65 px-2.5 py-1 text-[12.5px] font-bold text-white';
    $sides = array_filter([[$before, __('Before')], [$after, __('After')]], fn (array $side) => $side[0] !== null);
@endphp

@if ($before && $after)
    <div x-data="compare" class="relative aspect-[4/3] cursor-ew-resize touch-pan-y overflow-hidden rounded-[22px] bg-segment select-none sm:hidden"
         style="--p: 50%" x-bind:style="{ '--p': position + '%' }" data-test="compare"
         x-on:pointerdown="start($event)" x-on:pointermove="move($event)">
        <img src="{{ $after->url() }}" alt="{{ __('After') }}" draggable="false" class="pointer-events-none absolute inset-0 size-full object-cover">
        <img src="{{ $before->url() }}" alt="{{ __('Before') }}" draggable="false" class="compare-before pointer-events-none absolute inset-0 size-full object-cover">

        <span class="{{ $label }} start-3" aria-hidden="true">{{ __('Before') }}</span>
        <span class="{{ $label }} end-3" aria-hidden="true">{{ __('After') }}</span>

        {{-- For the keyboard and screen readers; touch and mouse drag anywhere on the frame. --}}
        <input type="range" min="0" max="100" x-model.number="position" aria-label="{{ __('Compare before and after') }}" class="peer sr-only">

        <span class="pointer-events-none absolute inset-y-0 start-(--p) -ms-px w-0.5 bg-white" aria-hidden="true"></span>
        <span class="pointer-events-none absolute start-(--p) top-1/2 -ms-[22px] -mt-[22px] flex size-11 items-center justify-center rounded-full bg-white text-[#111111] shadow-lg peer-focus-visible:ring-4 peer-focus-visible:ring-gold" dir="ltr" aria-hidden="true">
            <x-icon name="back" :size="18" class="!scale-x-100" />
            <x-icon name="forward" :size="18" class="!scale-x-100" />
        </span>
    </div>
@endif

<div @class(['gap-3', 'hidden sm:grid sm:grid-cols-2' => $before && $after, 'grid' => ! ($before && $after)])>
    @foreach ($sides as [$photo, $name])
        <figure class="relative overflow-hidden rounded-[22px]">
            <img src="{{ $photo->url() }}" alt="{{ $name }}" loading="lazy" class="aspect-[4/3] w-full bg-segment object-cover">
            <figcaption class="{{ $label }} start-3">{{ $name }}</figcaption>
        </figure>
    @endforeach
</div>
