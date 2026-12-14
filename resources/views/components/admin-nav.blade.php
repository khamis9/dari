{{--
    The main sections (App\Support\MainNav) as a floating glass tab bar on phones, inset 12px from the
    sides and bottom (above the home indicator), the active tab an icon in a gold pill with a bold label.
    The admin's Settings are in the avatar menu only (MainNav::tabs). From lg up the same sections are in the sidebar (x-sidebar).
--}}
@php($items = \App\Support\MainNav::tabs(auth()->user()))

<nav aria-label="{{ __('Main') }}" data-test="tab-bar"
    {{ $attributes->class('glass-thick glass-edge fixed inset-x-3 bottom-[max(12px,env(safe-area-inset-bottom))] z-30 grid grid-cols-3 rounded-[24px] p-1.5 leading-[normal]') }}
    {{-- Four or five sections: equal columns, but a long label ("Maintenance") takes the width it needs. --}}
    @if (count($items) !== 3) style="grid-template-columns: repeat({{ count($items) }}, minmax(max-content, 1fr))" @endif>
    @foreach ($items as $item)
        <a href="{{ $item['href'] }}" wire:navigate @if ($item['active']) aria-current="page" @endif
            @if (! empty($item['aria'])) aria-label="{{ $item['aria'] }}" @endif
            @class([
                'flex h-14 flex-col items-center justify-center gap-1 text-[12px]',
                'font-bold text-fg' => $item['active'],
                'font-semibold text-muted' => ! $item['active'],
            ])>
            <span @class([
                'relative flex h-[30px] items-center justify-center',
                'w-[52px] rounded-full bg-gold text-[#111111]' => $item['active'],
            ])>
                <x-icon :name="$item['icon']" />
                @if (($item['badge'] ?? 0) > 0)
                    <span data-test="unread-count" aria-hidden="true"
                          @class([
                              'absolute -end-1 -top-1.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full px-1 font-latin text-[11px] leading-none font-bold tabular',
                              'bg-[#111111] text-gold' => $item['active'],
                              'bg-gold text-[#111111] ring-2 ring-surface' => ! $item['active'],
                          ])>{{ $item['badge'] > 9 ? '9+' : $item['badge'] }}</span>
                @endif
            </span>
            {{ $item['label'] }}
        </a>
    @endforeach
</nav>
