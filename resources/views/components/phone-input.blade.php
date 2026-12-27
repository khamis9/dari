{{--
    A phone number with its country code: a flag and dial code button (Lebanon by default) before the number,
    opening a searchable list of countries (a bottom sheet on phones). Use with wire:model, which keeps holding
    the number as before (resources/js/phone.js). The number reads left to right in Arabic too.
--}}
@props(['label', 'description' => null])

@php($name = $attributes->wire('model')->value())

<flux:field>
    <flux:label>{{ $label }}</flux:label>

    @if ($description)
        <flux:description>{{ $description }}</flux:description>
    @endif

    <div x-data="phoneInput(@js(\App\Support\DialCountries::all()))" x-modelable="value" {{ $attributes->wire('model') }} data-test="phone-input">
        <div class="flex gap-2" dir="ltr">
            <button type="button" x-on:click="open" class="phone-country" data-test="phone-country"
                    aria-haspopup="dialog" x-bind:aria-label="@js(__('Country code')) + ': ' + country.name + ' +' + country.code">
                <span class="flag" aria-hidden="true" x-text="flag(iso)"></span>
                <span class="font-latin" x-text="'+' + country.code">+961</span>
                <flux:icon name="chevron-down" variant="micro" class="text-muted" />
            </button>

            <div class="min-w-0 flex-1">
                <flux:input type="tel" inputmode="tel" autocomplete="off" required dir="ltr" :invalid="$errors->has($name)"
                            x-bind:value="national" x-on:input="typed($event.target.value)" data-test="phone-number" />
            </div>
        </div>

        <dialog x-ref="sheet" class="sheet phone-sheet" aria-label="{{ __('Choose a country') }}" wire:ignore
                x-on:click="$event.target === $el && close()" data-test="phone-sheet">
            <div class="flex h-full flex-col">
                <div class="flex items-center justify-between gap-3 ps-5 pe-2.5 pt-2.5">
                    <h2 class="text-[17px] font-bold rtl:leading-[1.3]">{{ __('Choose a country') }}</h2>
                    <button type="button" x-on:click="close" class="grid size-11 place-items-center rounded-full text-muted hover:text-fg" aria-label="{{ __('Close') }}">
                        <flux:icon name="x-mark" variant="mini" />
                    </button>
                </div>

                <div class="px-5 pt-1 pb-3">
                    <input x-ref="search" x-model="search" type="search" class="sheet-search" autocomplete="off"
                           placeholder="{{ __('Search country or code') }}" aria-label="{{ __('Search country or code') }}"
                           x-on:keydown.enter.prevent="matches.length && choose(matches[0].iso)" data-test="phone-search">
                </div>

                <ul class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-2.5 pb-[max(10px,env(safe-area-inset-bottom))]" role="listbox">
                    <template x-for="option in matches" :key="option.iso">
                        <li>
                            <button type="button" role="option" class="sheet-option" x-on:click="choose(option.iso)"
                                    x-bind:aria-selected="option.iso === iso" x-bind:data-country="option.iso">
                                <span class="flag" aria-hidden="true" x-text="flag(option.iso)"></span>
                                <span class="min-w-0 flex-1 text-start" x-text="option.name"></span>
                                <span class="font-latin text-muted" dir="ltr" x-text="'+' + option.code"></span>
                            </button>
                        </li>
                    </template>
                    <li x-show="!matches.length" class="px-2.5 py-6 text-center text-[14px] text-muted">{{ __('No country found.') }}</li>
                </ul>
            </div>
        </dialog>
    </div>

    <flux:error :name="$name" />
</flux:field>
