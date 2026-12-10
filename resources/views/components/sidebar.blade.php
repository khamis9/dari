{{--
    Desktop sidebar (lg and up), on the start side (left in English, right in Arabic): logo and app name,
    the main sections (App\Support\MainNav; active = gold-tint with a gold bar), then theme, language,
    collapse, and the user menu at the bottom. Collapsed to icons, the labels stay as tooltips and for screen readers.
--}}
@php
    $user = auth()->user();
    $items = \App\Support\MainNav::items($user);
@endphp

<aside x-data="sidebar" data-test="sidebar"
    {{ $attributes->class('fixed inset-y-0 start-0 z-30 flex w-(--sidebar-w) flex-col border-e border-line bg-surface px-3.5 pt-5 pb-4 leading-[normal]') }}>
    <a href="{{ $user->homePath() }}" wire:navigate class="flex h-11 min-w-0 items-center gap-2.5 rounded-xl px-2.5 collapsed:justify-center collapsed:px-0">
        <x-app-logo class="h-7 w-10" />
        <span class="truncate text-[20px] font-extrabold ltr:tracking-[-0.3px] collapsed:hidden">{{ __(config('app.name')) }}</span>
    </a>

    <nav aria-label="{{ __('Main') }}" class="mt-[18px] flex flex-col gap-1">
        @foreach ($items as $item)
            <a href="{{ $item['href'] }}" wire:navigate @if ($item['active']) aria-current="page" @endif
               @if (! empty($item['aria'])) aria-label="{{ $item['aria'] }}" @endif
               x-bind:title="collapsed ? @js($item['label']) : null"
               @class([
                   'relative flex h-11 items-center gap-3 rounded-xl ps-5 pe-3 text-[14.5px] transition-colors collapsed:justify-center collapsed:px-0',
                   'bg-gold-tint font-bold text-fg' => $item['active'],
                   'font-medium text-fg-2 hover:bg-fg/5 hover:text-fg' => ! $item['active'],
               ])>
                @if ($item['active'])
                    <span class="absolute start-2 top-1/2 h-5 w-1 -translate-y-1/2 rounded-full bg-gold collapsed:start-1" aria-hidden="true"></span>
                @endif
                <x-icon :name="$item['icon']" :size="20" @class(['text-gold-text' => $item['active'], 'text-muted' => ! $item['active']]) />
                <span class="min-w-0 flex-1 truncate collapsed:sr-only">{{ $item['label'] }}</span>
                @if (($item['badge'] ?? 0) > 0)
                    <span data-test="unread-count" aria-hidden="true"
                          class="flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-gold px-1 font-latin text-[11px] leading-none font-bold text-[#111111] tabular collapsed:absolute collapsed:end-2.5 collapsed:top-1.5">{{ $item['badge'] > 9 ? '9+' : $item['badge'] }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    <div class="mt-auto flex flex-col gap-2 border-t border-line pt-3.5">
        <div class="flex items-center gap-1 collapsed:flex-col">
            <x-theme-toggle />
            <x-language-switch />
            <button type="button" x-on:click="toggle()" data-test="sidebar-toggle"
                    x-bind:aria-label="collapsed ? @js(__('Expand sidebar')) : @js(__('Collapse sidebar'))"
                    x-bind:aria-expanded="collapsed ? 'false' : 'true'"
                    x-bind:title="collapsed ? @js(__('Expand sidebar')) : @js(__('Collapse sidebar'))"
                    aria-label="{{ __('Collapse sidebar') }}"
                    class="ms-auto flex size-11 items-center justify-center rounded-xl text-fg-2 transition-colors hover:bg-fg/5 collapsed:ms-0">
                <x-icon name="sidebar" :stroke="1.8" />
            </button>
        </div>

        <x-user-menu variant="sidebar" />
    </div>
</aside>
