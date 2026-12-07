{{-- Zawaya's page header: optional breadcrumbs, Playfair title, muted description, wrapping actions. --}}
@props(['title', 'breadcrumbs' => null, 'description' => null])

<header {{ $attributes->class('flex flex-col gap-4') }}>
    @if ($breadcrumbs)
        <x-breadcrumbs :items="$breadcrumbs" />
    @endif
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0 flex-1 basis-60 space-y-1.5">
            <h1 class="font-heading text-[1.75rem] leading-tight font-semibold text-foreground wrap-anywhere sm:text-[2rem]">{{ $title }}</h1>
            @if ($description)
                <div class="text-[0.9375rem] text-muted-foreground wrap-anywhere">{{ $description }}</div>
            @endif
        </div>
        @if ($slot->isNotEmpty())
            <div class="flex max-w-full shrink-0 flex-wrap items-center gap-2 sm:ms-auto">{{ $slot }}</div>
        @endif
    </div>
</header>
