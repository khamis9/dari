{{--
    "Good morning," and the name below it (Beirut time); the first name unless $name is given.
    $desktop: the desktop page header instead: today's date above "Good morning, Georges" on one line.
--}}
@props(['name' => null, 'desktop' => false])

@php
    $now = now('Asia/Beirut');
    $hour = $now->hour;
    $salutation = match (true) {
        $hour >= 5 && $hour < 12 => __('Good morning,'),
        $hour >= 12 && $hour < 18 => __('Good afternoon,'),
        default => __('Good evening,'),
    };
@endphp

@if ($desktop)
    <section {{ $attributes }}>
        <p class="text-[14px] font-medium text-muted rtl:text-[15px]">{{ $now->translatedFormat('l, j F') }}</p>
        <h1 class="mt-0.5 text-[30px] font-extrabold ltr:tracking-[-0.8px] rtl:font-bold rtl:leading-[1.3]">{{ $salutation }} <bdi>{{ $name ?? auth()->user()->firstName() }}</bdi></h1>
    </section>
@else
    <section {{ $attributes }}>
        <p class="text-[14px] font-medium text-muted rtl:text-[15px]">{{ $salutation }}</p>
        <h1 class="mt-0.5 text-[30px] font-extrabold ltr:tracking-[-0.8px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $name ?? auth()->user()->firstName() }}</bdi></h1>
    </section>
@endif
