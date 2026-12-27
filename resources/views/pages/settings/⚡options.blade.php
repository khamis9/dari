<?php

use App\Enums\OptionList;
use App\Models\Option;
use App\Support\Options;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Settings > Options: the lists admins manage (add, rename, order, hide), and those that drive calculations or
| steps, whose names can be changed.
*/
new #[Title('Options')] class extends Component {
    public function mount(): void
    {
        $this->authorize('viewAny', Option::class);
    }
}; ?>

@php
    // Sub-types are inside their service type.
    $managed = array_filter(OptionList::managed(), fn (OptionList $list) => $list !== OptionList::ServiceSubtype);
    $sections = [
        'managed' => [__('Lists you manage'), __('Add, rename, reorder or hide what forms offer.'), $managed],
        'fixed' => [__('Names you can change'), __('These follow fixed steps or dates, so only their names can change.'), OptionList::fixed()],
    ];
@endphp

<div>
    @include('partials.settings-heading')

    <x-pages::settings.layout current="options" :heading="__('Options')" :subheading="__('The choices in the app’s lists, each with an English and an Arabic name.')">
        <div class="flex flex-col gap-6">
            @foreach ($sections as $key => [$heading, $text, $lists])
                <section aria-labelledby="options-{{ $key }}" data-test="lists-{{ $key }}">
                    <h3 id="options-{{ $key }}" class="text-[15px] font-bold">{{ $heading }}</h3>
                    <p class="mt-0.5 text-[13px] leading-relaxed text-muted">{{ $text }}</p>
                    <ul class="mt-2 divide-y divide-line">
                        @foreach ($lists as $list)
                            @php($options = Options::all($list))
                            @php($missing = $options->filter(fn (Option $o) => $o->missingLocale() !== null)->count())
                            <li wire:key="list-{{ $list->value }}">
                                <a href="{{ route('admin.options.show', $list->value) }}" wire:navigate class="pressable flex min-h-14 items-center gap-3 py-2.5" data-test="list-{{ $list->value }}">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$list->icon()" :size="18" /></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[14.5px] font-semibold">{{ $list->label() }}</span>
                                        <span class="mt-0.5 block text-[12.5px] text-muted">
                                            {{ trans_choice(':count option|:count options', $options->count()) }}@if ($missing > 0) · <span class="font-semibold text-gold-text">{{ trans_choice(':count name missing|:count names missing', $missing) }}</span>@endif
                                        </span>
                                    </span>
                                    <x-icon name="forward" :size="18" class="text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    </x-pages::settings.layout>
</div>
