{{--
    The app's dropdown: a field like the others that opens our own list instead of the browser's, under it on
    larger screens and as a bottom sheet on phones (resources/js/picker.js). Use it like an input, with
    wire:model or wire:model.live.

    $options: a list of ['value' => ..., 'label' => ...], and optionally 'detail' (a second line), 'group' (a
    heading, options of a group following one another) and 'search' (more words that find it). Lists longer than
    SEARCH_FROM get a search box.
    $placeholder: shown while nothing is chosen. A choice of "none" is an option with an empty value.
    $add: for admins, "Add option" at the bottom (App\Livewire\Concerns\AddsOptions): ['field' => the property],
    and 'groups' => [value, label] options for a region, or 'uses' => value => label for a property type.
--}}
@props(['label', 'options', 'placeholder' => null, 'description' => null, 'disabled' => false, 'required' => false, 'add' => null, 'name' => null])

@php
    $searchFrom = 8;
    $model = $attributes->wire('model')->value();
    $name ??= $model;
    $id = 'picker-'.\Illuminate\Support\Str::slug(str_replace(['.', '_'], '-', $name));

    $options = collect($options)->map(fn (array $o): array => array_filter(['value' => (string) $o['value']] + $o, fn ($part) => $part !== null))->values();

    // The choice drawn by the server, before the script takes over.
    $value = $model ? (string) data_get(\Livewire\Livewire::current(), $model) : '';
    $chosen = $options->firstWhere('value', $value)['label'] ?? null;

    $invalid = $errors->has($name);
    $add = $add !== null && auth()->user()?->can('create', \App\Models\Option::class) ? $add : null;
    $config = ['id' => $id, 'searchFrom' => $searchFrom, 'add' => $add === null ? null : ['field' => $add['field'], 'defaults' => (object) ($add['defaults'] ?? [])]];
@endphp

<flux:field>
    <flux:label id="{{ $id }}-label">{{ $label }}</flux:label>

    @if ($description)
        <flux:description id="{{ $id }}-description">{{ $description }}</flux:description>
    @endif

    <div x-data="picker(@js($config))" x-modelable="value" data-options="{{ $options->toJson(JSON_UNESCAPED_UNICODE) }}" data-picker="{{ $name }}"
         {{ $attributes->whereStartsWith(['wire:model', 'x-model', 'wire:key', 'data-test']) }}>
        <button type="button" x-ref="trigger" x-on:click="open" x-on:keydown="triggerKey" class="picker-field" id="{{ $id }}"
                role="combobox" aria-haspopup="dialog" aria-expanded="false" x-bind:aria-expanded="isOpen" aria-controls="{{ $id }}-list"
                aria-labelledby="{{ $id }}-label" aria-describedby="{{ $description ? $id.'-description ' : '' }}{{ $id }}-error"
                @if ($required) aria-required="true" @endif @if ($invalid) aria-invalid="true" @endif @disabled($disabled)>
            <span @class(['min-w-0 flex-1 truncate text-start', 'text-muted' => $chosen === null]) x-bind:class="{ 'text-muted': !current }" data-picker-value
                  x-text="current?.label ?? @js($placeholder ?? __('Choose'))">{{ $chosen ?? $placeholder ?? __('Choose') }}</span>
            <flux:icon name="chevron-down" variant="micro" class="shrink-0 text-muted" />
        </button>

        <dialog x-ref="sheet" class="sheet picker-sheet" x-bind:data-long="searchable" aria-labelledby="{{ $id }}-label" wire:ignore
                x-on:click="$event.target === $el && close()" x-on:close="closed()"
                x-on:cancel="if (adding) { $event.preventDefault(); stopAdding() }">
            {{-- The list --}}
            <div class="flex min-h-0 flex-1 flex-col" x-show="!adding">
                <div class="flex items-center justify-between gap-3 ps-5 pe-2.5 pt-2.5 sm:hidden">
                    <h2 class="min-w-0 truncate text-[17px] font-bold rtl:leading-[1.3]">{{ $label }}</h2>
                    <button type="button" x-on:click="close" class="grid size-11 shrink-0 place-items-center rounded-full text-muted hover:text-fg" aria-label="{{ __('Close') }}">
                        <flux:icon name="x-mark" variant="mini" />
                    </button>
                </div>

                <div class="px-5 pt-1 pb-3 sm:px-2.5 sm:pt-2.5 sm:pb-2" x-show="searchable">
                    <input x-ref="search" type="search" class="sheet-search" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="true"
                           aria-controls="{{ $id }}-list" x-bind:aria-activedescendant="activeId" x-bind:value="query" x-on:input="search($event.target.value)" x-on:keydown="key"
                           placeholder="{{ __('Search') }}" aria-label="{{ __('Search') }}: {{ $label }}">
                </div>
                <p class="sr-only" aria-live="polite" x-text="query && isOpen ? @js(__('Results: :count')).replace(':count', matches.length) : ''"></p>

                <div x-ref="list" id="{{ $id }}-list" role="listbox" tabindex="0" aria-labelledby="{{ $id }}-label" x-bind:aria-activedescendant="activeId" x-on:keydown="key"
                     class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-2.5 pb-2.5 outline-none sm:px-1.5 sm:pb-1.5" x-bind:class="searchable ? '' : 'sm:pt-1.5'">
                    <template x-for="group in groups" x-bind:key="group.key">
                        <div x-bind:role="group.name ? 'group' : 'none'" x-bind:aria-label="group.name || null">
                            <p x-show="group.name" x-text="group.name" class="px-2.5 pt-3 pb-1 text-[12.5px] font-semibold text-muted" aria-hidden="true"></p>
                            <template x-for="option in group.items" x-bind:key="option.value">
                                <div role="option" class="sheet-option" x-bind:id="'{{ $id }}-option-' + option.index" x-bind:data-value="option.value"
                                     x-bind:aria-selected="option.value === (current?.value ?? null)" x-bind:data-active="option.index === active"
                                     x-on:pointermove="active = option.index" x-on:click="choose(option.value)">
                                    <span class="min-w-0 flex-1 text-start wrap-anywhere">
                                        <bdi x-text="option.label"></bdi>
                                        <bdi x-show="option.detail" x-text="option.detail" class="mt-0.5 block w-fit text-[12.5px] font-normal text-muted"></bdi>
                                    </span>
                                    <span x-show="option.value === (current?.value ?? null)" class="shrink-0 text-gold-text"><x-icon name="check" :size="17" :stroke="2.4" /></span>
                                </div>
                            </template>
                        </div>
                    </template>
                    <p x-show="!matches.length" class="px-2.5 py-6 text-center text-[14px] text-muted">{{ $add ? __('Nothing found. You can add it below.') : __('Nothing found.') }}</p>
                </div>

                @if ($add)
                    <div class="border-t border-line p-2.5 pb-[max(10px,env(safe-area-inset-bottom))] sm:p-1.5">
                        <button type="button" x-on:click="startAdding" class="sheet-option font-semibold" data-picker-add>
                            <x-icon name="plus" :size="18" :stroke="2.2" class="text-gold-text" />{{ __('Add option') }}
                        </button>
                    </div>
                @endif
            </div>

            {{-- "Add option": inside the page's form, so no form of its own; Enter saves it. --}}
            @if ($add)
                <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto overscroll-contain p-5 sm:p-4" x-show="adding" x-ref="form" role="group" aria-label="{{ __('Add option') }}"
                     x-on:keydown.enter="if ($event.target.matches('input:not([type=radio])')) { $event.preventDefault(); save() }">
                    <h2 class="text-[16px] font-bold rtl:leading-[1.3]">{{ __('Add option') }}</h2>

                    @foreach (['name_en' => ['nameEn', __('English name'), 'ltr', 'en'], 'name_ar' => ['nameAr', __('Arabic name'), 'rtl', 'ar']] as $field => [$ref, $text, $dir, $lang])
                        <label class="grid gap-2 text-sm font-semibold">
                            {{ $text }}
                            <input x-ref="{{ $ref }}" x-model="form.{{ $field }}" type="text" dir="{{ $dir }}" lang="{{ $lang }}" maxlength="80" autocomplete="off" class="sheet-search font-normal"
                                   x-bind:aria-invalid="!!errors.{{ $field }}" aria-describedby="{{ $id }}-{{ $field }}-error" data-picker-add-{{ $lang }}>
                            <span class="field-error" id="{{ $id }}-{{ $field }}-error" role="alert" x-show="errors.{{ $field }}" x-text="errors.{{ $field }}"></span>
                        </label>
                    @endforeach

                    @isset($add['groups'])
                        <div class="grid gap-2">
                            <x-picker x-model.parent="form.group" :name="$name.'-group'" :label="__('Governorate')" :options="$add['groups']" :placeholder="__('Choose a governorate')" />
                            <span class="field-error" role="alert" x-show="errors.group" x-text="errors.group"></span>
                        </div>
                    @endisset

                    @isset($add['uses'])
                        <fieldset class="grid gap-1">
                            <legend class="mb-1 text-sm font-semibold">{{ __('Where it can be used') }}</legend>
                            @foreach ($add['uses'] as $use => $text)
                                <label class="flex min-h-11 cursor-pointer items-center gap-3 text-[14.5px]">
                                    <input type="radio" x-model="form.use" value="{{ $use }}" class="size-5 accent-(--fg)">
                                    {{ $text }}
                                </label>
                            @endforeach
                        </fieldset>
                    @endisset

                    <div class="mt-auto flex items-center gap-2 pt-1 pb-[env(safe-area-inset-bottom)]">
                        <x-button size="sm" class="flex-1" x-on:click="save" x-bind:disabled="saving" data-picker-add-save>{{ __('Add') }}</x-button>
                        <x-button size="sm" variant="link" x-on:click="stopAdding">{{ __('Cancel') }}</x-button>
                    </div>
                </div>
            @endif
        </dialog>
    </div>

    <flux:error :name="$name" id="{{ $id }}-error" />
</flux:field>
