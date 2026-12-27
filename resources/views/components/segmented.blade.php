{{--
    One choice out of a few, as a segmented control in a form (the chosen one a black pill with gold text).
    $options: value => label; $icons: value => x-icon name. The wire:model goes to the radios.
--}}
@props(['legend', 'name', 'options', 'columns' => 'grid-cols-2', 'icons' => []])

<fieldset data-test="{{ $name }}">
    <legend class="mb-2 text-sm font-medium text-fg">{{ $legend }}</legend>
    <div class="grid gap-0.5 rounded-[14px] bg-segment p-1 dark:bg-[#262626] {{ $columns }}">
        @foreach ($options as $value => $label)
            <label class="flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[11px] px-2 py-1 text-center leading-tight text-[14px] font-semibold text-muted transition-colors has-checked:bg-ink has-checked:font-bold has-checked:text-gold has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus)">
                <input type="radio" name="{{ $name }}" value="{{ $value }}" {{ $attributes->whereStartsWith('wire:model') }} class="sr-only">
                @isset($icons[$value])
                    <x-icon :name="$icons[$value]" :size="16" />
                @endisset
                {{ $label }}
            </label>
        @endforeach
    </div>
    <flux:error :name="$name" />
</fieldset>
