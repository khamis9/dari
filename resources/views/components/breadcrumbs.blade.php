{{--
    Desktop breadcrumbs above a page's header: [label => url] pairs, the last one (url null) the page itself.
    Muted links, "/" between them, the current page in ink.
--}}
@props(['items'])

<nav aria-label="{{ __('Breadcrumb') }}" {{ $attributes->class('text-[13.5px] leading-[normal] text-muted') }}>
    <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
        @foreach ($items as [$label, $href])
            <li class="flex min-w-0 items-center gap-2">
                @if (! $loop->first)
                    <span aria-hidden="true">/</span>
                @endif
                @if ($href && ! $loop->last)
                    <a href="{{ $href }}" wire:navigate class="max-w-64 truncate rounded transition-colors hover:text-fg hover:underline"><bdi>{{ $label }}</bdi></a>
                @else
                    <span aria-current="page" class="max-w-80 truncate font-semibold text-fg"><bdi>{{ $label }}</bdi></span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
