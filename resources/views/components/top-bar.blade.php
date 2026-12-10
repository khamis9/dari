{{--
    Top bar of a detail screen (on phones it replaces the app header): a back link, an optional
    centred title, and the screen's action (usually "Edit") in the slot.
    $label: visible text after the chevron (e.g. the building's name); $backLabel: spoken name of an icon-only back link.
    On phones it is sticky glass, like the header (so its text is ink, not muted).
    $crumbs: [label, url] pairs for desktop (lg and up), where breadcrumbs replace the bar and the page's
    own header carries its actions. Without them the bar stays on desktop too, in the page.
--}}
@props(['back', 'label' => null, 'backLabel' => null, 'title' => null, 'crumbs' => null])

<div {{ $attributes->class(['flex items-center justify-between gap-2 py-2.5 leading-[normal] max-lg:glass max-lg:sticky max-lg:top-0 max-lg:z-30 max-lg:-mx-5 max-lg:mb-2 max-lg:border-b max-lg:border-[var(--glass-edge)] max-lg:px-3 max-lg:pt-[max(10px,env(safe-area-inset-top))]', 'lg:hidden' => $crumbs, 'lg:-mx-2' => ! $crumbs]) }}>
    <a href="{{ $back }}" wire:navigate data-test="back-link"
        @if (! $label) aria-label="{{ $backLabel ?? __('Back') }}" @endif
        @class([
            'flex h-11 min-w-0 items-center rounded-xl transition-colors hover:bg-fg/5',
            'gap-0.5 px-2 text-[14px] font-semibold text-fg lg:text-muted' => $label,
            'w-11 shrink-0 justify-center' => ! $label,
        ])>
        <x-icon name="back" :size="22" class="text-fg" />
        @if ($label)
            <span class="truncate"><bdi>{{ $label }}</bdi></span>
        @endif
    </a>

    @if ($title)
        <span class="truncate text-[15px] font-semibold text-fg lg:text-muted">{{ $title }}</span>
    @endif

    <div class="flex min-w-11 shrink-0 items-center justify-end">{{ $slot }}</div>
</div>

@if ($crumbs)
    <x-breadcrumbs :items="$crumbs" class="mb-4 max-lg:hidden" />
@endif
