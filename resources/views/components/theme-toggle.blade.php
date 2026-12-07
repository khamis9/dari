{{--
    Light → Dark → Auto. Uses Flux's appearance store ($flux.appearance), the same one the
    Settings → Appearance page edits, so both always agree. The icon shows the current choice.
--}}
<button type="button"
    x-data
    x-on:click="$flux.appearance = ({ light: 'dark', dark: 'system' })[$flux.appearance] ?? 'light'"
    x-bind:aria-label="({ light: @js(__('Theme: Light')), dark: @js(__('Theme: Dark')) })[$flux.appearance] ?? @js(__('Theme: Auto'))"
    aria-label="{{ __('Theme') }}"
    data-test="theme-toggle"
    {{ $attributes->class('flex size-11 items-center justify-center rounded-xl text-fg-2 transition-colors hover:bg-fg/5') }}>
    <x-icon name="sun" :stroke="1.8" x-show="$flux.appearance === 'light'" x-cloak />
    <x-icon name="moon" :stroke="1.8" x-show="$flux.appearance === 'dark'" x-cloak />
    <x-icon name="auto" :stroke="1.8" x-show="$flux.appearance !== 'light' && $flux.appearance !== 'dark'" x-cloak />
</button>
