{{-- Zawaya's welcome card: "Good morning, Georges" (Beirut time, first name) with a faint mark as a watermark. --}}
@php
    $hour = now('Asia/Beirut')->hour;
    $name = \Illuminate\Support\Str::before(trim(auth()->user()->name).' ', ' ');
@endphp

<div {{ $attributes->class('relative overflow-hidden rounded-2xl border bg-card px-6 py-7 shadow-soft sm:px-8 sm:py-9') }}>
    <x-app-logo-icon class="pointer-events-none absolute -end-6 -bottom-8 size-36 text-foreground opacity-[0.04] select-none" aria-hidden="true" />
    <h1 class="relative font-heading text-[1.75rem] leading-tight font-semibold text-foreground sm:text-[2rem]">
        @if ($hour >= 5 && $hour < 12)
            {!! __('Good morning, :name', ['name' => '<bdi>'.e($name).'</bdi>']) !!}
        @elseif ($hour >= 12 && $hour < 18)
            {!! __('Good afternoon, :name', ['name' => '<bdi>'.e($name).'</bdi>']) !!}
        @else
            {!! __('Good evening, :name', ['name' => '<bdi>'.e($name).'</bdi>']) !!}
        @endif
    </h1>
</div>
