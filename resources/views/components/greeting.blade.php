{{-- "Good morning, Georges": the time of day in Beirut and the user's first name. --}}
@php
    $hour = now('Asia/Beirut')->hour;
    $name = \Illuminate\Support\Str::before(trim(auth()->user()->name).' ', ' ');
    $evening = $hour >= 18 || $hour < 5;
@endphp

<div {{ $attributes->class('flex items-center gap-3') }}>
    <span @class([
        'flex size-11 shrink-0 items-center justify-center rounded-full',
        'bg-amber-100 text-amber-600 dark:bg-amber-400/15 dark:text-amber-300' => ! $evening,
        'bg-brand-100 text-brand-700 dark:bg-brand-900 dark:text-brand-200' => $evening,
    ]) aria-hidden="true">
        <flux:icon :icon="$evening ? 'moon' : 'sun'" variant="solid" class="size-6" />
    </span>
    <flux:heading size="xl" level="1" class="min-w-0 text-2xl! font-semibold wrap-anywhere">
        @if ($hour >= 5 && $hour < 12)
            {!! __('Good morning, :name', ['name' => '<bdi>'.e($name).'</bdi>']) !!}
        @elseif ($hour >= 12 && $hour < 18)
            {!! __('Good afternoon, :name', ['name' => '<bdi>'.e($name).'</bdi>']) !!}
        @else
            {!! __('Good evening, :name', ['name' => '<bdi>'.e($name).'</bdi>']) !!}
        @endif
    </flux:heading>
</div>
