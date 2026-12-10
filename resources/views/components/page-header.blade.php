{{-- A page title with an optional muted description and actions that wrap (on desktop: 30px, actions on the end side). --}}
@props(['title', 'description' => null])

<header {{ $attributes->class('flex flex-wrap items-end justify-between gap-3 leading-[normal]') }}>
    <div class="min-w-0 flex-1 basis-56">
        <h1 class="text-[26px] font-extrabold wrap-anywhere ltr:tracking-[-0.6px] rtl:font-bold rtl:leading-[1.3] lg:text-[30px] lg:ltr:tracking-[-0.8px]">{{ $title }}</h1>
        @if ($description)
            <div class="mt-1 text-[14px] text-muted wrap-anywhere">{{ $description }}</div>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex shrink-0 flex-wrap items-center gap-2 lg:gap-2.5">{{ $slot }}</div>
    @endif
</header>
