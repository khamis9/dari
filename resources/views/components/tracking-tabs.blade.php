{{-- The four tracking areas, as links styled like the app's segmented filters: 2 per row on phones. --}}
@props(['current'])

@php
    $tabs = [];
    foreach (\App\Enums\TrackingArea::cases() as $area) {
        $tabs[$area->value] = [$area->label(), route('admin.tracking.index', ['area' => $area->value])];
    }
    $tabs = array_slice($tabs, 0, 2) + ['petty_cash' => [__('Petty cash'), route('admin.petty-cash.index')]] + array_slice($tabs, 2);
@endphp

<nav aria-label="{{ __('Tracking') }}" data-test="tracking-tabs"
     class="grid grid-cols-2 gap-0.5 rounded-[14px] bg-segment p-1 lg:flex lg:gap-1 lg:self-start lg:rounded-xl">
    @foreach ($tabs as $key => [$label, $url])
        <a href="{{ $url }}" wire:navigate @if ($current === $key) aria-current="page" @endif
           class="flex h-11 items-center justify-center rounded-[11px] px-2 text-center text-[13px] leading-tight font-semibold text-muted transition-colors hover:text-fg aria-[current=page]:bg-ink aria-[current=page]:font-bold aria-[current=page]:text-gold lg:h-[38px] lg:rounded-[9px] lg:px-4 lg:text-[13.5px] lg:whitespace-nowrap">
            {{ $label }}
        </a>
    @endforeach
</nav>
