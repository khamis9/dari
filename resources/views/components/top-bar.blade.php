{{--
    Top bar of a detail screen (on phones it replaces the app header): a back link, an optional
    centred title, and the screen's action (usually "Edit") in the slot.
    $label: visible text after the chevron (e.g. the building's name); $backLabel: spoken name of an icon-only back link.
--}}
@props(['back', 'label' => null, 'backLabel' => null, 'title' => null])

<div {{ $attributes->class('-mx-2 flex items-center justify-between gap-2 py-2.5 leading-[normal]') }}>
    <a href="{{ $back }}" wire:navigate data-test="back-link"
        @if (! $label) aria-label="{{ $backLabel ?? __('Back') }}" @endif
        @class([
            'flex h-11 min-w-0 items-center rounded-xl transition-colors hover:bg-fg/5',
            'gap-0.5 px-2 text-[14px] font-semibold text-muted' => $label,
            'w-11 shrink-0 justify-center' => ! $label,
        ])>
        <x-icon name="back" :size="22" class="text-fg" />
        @if ($label)
            <span class="truncate"><bdi>{{ $label }}</bdi></span>
        @endif
    </a>

    @if ($title)
        <span class="truncate text-[15px] font-semibold text-muted">{{ $title }}</span>
    @endif

    <div class="flex min-w-11 shrink-0 items-center justify-end">{{ $slot }}</div>
</div>
