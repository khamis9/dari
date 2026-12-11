{{--
    A search box: magnifier, the input (attributes go to it: x-model or wire:model), and an optional muted
    hint on the end side (1280px and up). "lg": the clients list's main search, 48px with 16px text (no zoom on iPhone).
--}}
@props(['placeholder', 'hint' => null, 'size' => 'md'])

<label {{ $attributes->only('class')->class([
    'flex min-w-0 items-center gap-2.5 border bg-surface text-fg transition-[border-color,box-shadow] focus-within:border-(--focus) focus-within:ring-1 focus-within:ring-(--focus)',
    'h-10 rounded-xl border-border px-3' => $size === 'md',
    'h-12 rounded-[14px] border-border px-4' => $size === 'lg',
]) }}>
    <x-icon name="search" :size="$size === 'lg' ? 19 : 16" class="text-muted" />
    <input type="search" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" autocomplete="off" spellcheck="false"
           {{ $attributes->except('class')->class([
               'min-w-0 flex-1 self-stretch bg-transparent [unicode-bidi:plaintext] outline-none placeholder:text-muted [&::-webkit-search-cancel-button]:cursor-pointer',
               'text-[14px]' => $size === 'md',
               'text-base' => $size === 'lg',
           ]) }}>
    @if ($hint)
        <span class="shrink-0 text-[12.5px] text-muted max-xl:hidden">{{ $hint }}</span>
    @endif
</label>
