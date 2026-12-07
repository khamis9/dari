{{-- Zawaya's breadcrumbs: muted links, a mirrored chevron, the current page in ink. $items: [[label, href|null], ...] --}}
@props(['items'])

<nav aria-label="Breadcrumb" {{ $attributes->class('text-sm') }}>
    <ol class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-muted-foreground">
        @foreach ($items as [$label, $href])
            <li class="flex min-w-0 items-center gap-1.5">
                @if (! $loop->first)
                    <flux:icon.chevron-right variant="micro" class="shrink-0 rtl:-scale-x-100" aria-hidden="true" />
                @endif
                @if ($href)
                    <a href="{{ $href }}" wire:navigate class="relative truncate rounded-md transition-colors hover:text-foreground focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45 after:absolute after:-inset-x-1 after:-inset-y-3 after:content-['']" dir="auto">{{ $label }}</a>
                @else
                    <span class="truncate text-foreground" aria-current="page" dir="auto">{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
