{{-- "Good morning," and the name below it (Beirut time); the first name unless $name is given. --}}
@props(['name' => null])

@php
    $hour = now('Asia/Beirut')->hour;
    $salutation = match (true) {
        $hour >= 5 && $hour < 12 => __('Good morning,'),
        $hour >= 12 && $hour < 18 => __('Good afternoon,'),
        default => __('Good evening,'),
    };
@endphp

<section {{ $attributes }}>
    <p class="text-[14px] font-medium text-muted rtl:text-[15px]">{{ $salutation }}</p>
    <h1 class="mt-0.5 text-[30px] font-extrabold ltr:tracking-[-0.8px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $name ?? auth()->user()->firstName() }}</bdi></h1>
</section>
