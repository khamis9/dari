<?php

use App\Enums\Governorate;
use App\Enums\OptionList;
use App\Models\Option;
use App\Support\Options;
use App\Validation\OptionRules;
use Flux\Flux;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Settings > Options > one list. A managed list: add, rename, reorder (drag, or the arrows), hide or show, and
| delete what no record uses. A list that drives calculations or steps: names only.
*/
new #[Title('Options')] class extends Component {
    #[Locked]
    public OptionList $list;

    /** The service type whose sub-types these are. */
    #[Locked]
    public ?string $parent = null;

    /** The option in the form, or null for a new one. */
    #[Locked]
    public ?int $editing = null;

    #[Locked]
    public ?int $deleting = null;

    public string $name_en = '';
    public string $name_ar = '';
    public string $plural_en = '';
    public string $plural_ar = '';
    public string $group = '';
    public string $use = 'standalone';

    public function mount(OptionList $list, ?string $parent = null): void
    {
        $this->authorize('viewAny', Option::class);

        $this->list = $list;
        $this->parent = $parent;

        // Sub-types always under their type, and nothing else under anything.
        abort_unless(($this->list === OptionList::ServiceSubtype) === ($parent !== null), 404);
        abort_if($parent !== null && $this->type() === null, 404);
    }

    public function type(): ?Option
    {
        return $this->parent === null ? null : Options::find(OptionList::ServiceType, $this->parent);
    }

    /** One of this list's options, whatever id the browser sends. */
    private function option(int $id): Option
    {
        return Options::all($this->list, $this->parent)->firstWhere('id', $id) ?? abort(404);
    }

    public function add(): void
    {
        $this->authorize('create', Option::class);
        abort_unless($this->list->isManaged(), 404);

        $this->reset('editing', 'name_en', 'name_ar', 'plural_en', 'plural_ar', 'group', 'use');
        $this->resetErrorBag();

        Flux::modal('option-form')->show();
    }

    public function edit(int $id): void
    {
        $option = $this->option($id);
        $this->authorize('update', $option);

        $this->editing = $option->id;
        foreach (['name_en', 'name_ar', 'plural_en', 'plural_ar', 'group'] as $field) {
            $this->{$field} = (string) $option->{$field};
        }
        $this->use = $option->usableFor();
        $this->resetErrorBag();

        Flux::modal('option-form')->show();
    }

    public function save(): void
    {
        $option = $this->editing === null ? null : $this->option($this->editing);
        $option ? $this->authorize('update', $option) : $this->authorize('create', Option::class);
        abort_if($option === null && ! $this->list->isManaged(), 404);

        $this->resetErrorBag();
        $data = OptionRules::check($this->list, $this->only('name_en', 'name_ar', 'plural_en', 'plural_ar', 'group', 'use'), $this->parent, $option);

        if ($option === null) {
            Option::add($this->list, $data, $this->parent);
        } else {
            // Moved to another governorate: last there.
            $moved = isset($data['group']) && $data['group'] !== $option->group;
            $option->fill($data)->save();
            if ($moved) {
                $option->moveTo(PHP_INT_MAX);
            }
        }

        Flux::modal('option-form')->close();
        Flux::toast(variant: 'success', text: $option ? __('Option saved.') : __('Option added.'));
    }

    /** From dragging: its place among those it is listed with, from 0. */
    public function move(int $id, int $place): void
    {
        $option = $this->option($id);
        $this->authorize('update', $option);
        abort_unless($this->list->isManaged(), 404);

        $option->moveTo($place);
    }

    /** From the arrows. */
    public function shift(int $id, int $by): void
    {
        $option = $this->option($id);

        $this->move($id, $option->siblings()->search(fn (Option $o): bool => $o->id === $id) + ($by <=> 0));
    }

    public function toggle(int $id): void
    {
        $option = $this->option($id);

        // Showing one again is always fine.
        $option->isHidden() ? $this->authorize('update', $option) : $this->authorize('hide', $option);

        $option->hidden_at = $option->isHidden() ? null : now();
        $option->save();
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('delete', $this->option($id));
        $this->deleting = $id;

        Flux::modal('delete-option')->show();
    }

    public function delete(): void
    {
        $option = $this->option((int) $this->deleting);
        // Asked again: something may have started using it.
        $this->authorize('delete', $option);

        $option->remove();
        $this->reset('deleting');

        Flux::modal('delete-option')->close();
        Flux::toast(variant: 'success', text: __('Option deleted.'));
    }
}; ?>

@php
    $managed = $list->isManaged();
    $options = Options::all($list, $parent);
    $used = Options::usage($list);
    $visible = $options->reject->isHidden()->count();
    $groups = $list === OptionList::Region
        ? $options->groupBy('group')->mapWithKeys(fn ($items, $group) => [Governorate::tryFrom($group)?->label() ?? '' => $items])
        : collect(['' => $options]);
    $type = $this->type();
    $heading = $type ? $type->label() : $list->label();
    $back = $type ? route('admin.options.show', OptionList::ServiceType->value) : route('admin.options.index');
    $types = $list === OptionList::PropertyType;
    $current = $editing ? $options->firstWhere('id', $editing) : null;
    $uses = ['standalone' => __('Standalone properties'), 'units' => __('Units in a building'), 'both' => __('Units and standalone properties')];
    // Units start as apartments.
    $offered = $current?->equals(\App\Enums\PropertyType::Apartment) ? array_diff_key($uses, ['standalone' => 1]) : $uses;
    $subtypes = $list === OptionList::ServiceType ? Options::all(OptionList::ServiceSubtype)->countBy('parent') : null;
    $action = 'flex size-11 shrink-0 items-center justify-center rounded-xl text-muted transition-colors hover:bg-fg/5 hover:text-fg disabled:pointer-events-none disabled:opacity-30';
@endphp

<div>
    @include('partials.settings-heading')

    <x-pages::settings.layout current="options" :heading="$heading" :subheading="match (true) {
        ! $managed => __('Only the names can change here: the steps and dates behind them stay the same.'),
        $type !== null => __('The kinds of this service type.'),
        default => __('Hidden options are no longer offered in forms. Records that have them keep them.'),
    }">
        <x-slot:actions>
            @if ($managed)
                <x-button size="sm" icon="plus" wire:click="add" data-test="add-option">{{ __('Add') }}</x-button>
            @endif
        </x-slot:actions>

        <a href="{{ $back }}" wire:navigate class="-mt-1 mb-2 inline-flex min-h-11 items-center gap-1.5 rounded-lg text-[14px] font-semibold text-muted hover:text-fg" data-test="back">
            <x-icon name="back" :size="16" />{{ $type ? OptionList::ServiceType->label() : __('Options') }}
        </a>

        @if ($options->isEmpty())
            <x-empty-state :icon="$list->icon()">{{ __('Nothing in this list yet.') }}</x-empty-state>
        @endif

        @foreach ($groups as $group => $items)
            @if ($group !== '')
                <h3 class="mt-4 text-[13px] font-semibold text-muted">{{ $group }}</h3>
            @endif
            <ul class="divide-y divide-line" wire:key="group-{{ $loop->index }}" @if ($managed) wire:sort="move" @endif>
                @foreach ($items->values() as $option)
                    @php($count = $used[$option->value] ?? 0)
                    @php($label = $option->label())
                    @php($canHide = $managed && ! $option->isProtected() && ! ($list->isRequired() && $visible === 1))
                    <li wire:key="option-{{ $option->id }}" @if ($managed) wire:sort:item="{{ $option->id }}" @endif data-test="option" data-value="{{ $option->value }}"
                        class="flex flex-wrap items-center gap-x-1 bg-surface py-2 sm:flex-nowrap">
                        @if ($managed)
                            <span wire:sort:handle class="-ms-2 flex size-11 shrink-0 cursor-grab touch-none items-center justify-center text-muted" title="{{ __('Drag to reorder') }}" aria-hidden="true"><x-icon name="grip" :size="18" /></span>
                        @endif

                        <div @class(['min-w-0 flex-1 py-1', 'opacity-60' => $option->isHidden()])>
                            <p class="text-[14.5px] font-semibold wrap-anywhere"><bdi>{{ $label }}</bdi></p>
                            <p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-[12.5px] text-muted">
                                @if ($missing = $option->missingLocale())
                                    <span class="font-semibold text-gold-text" data-test="missing">{{ $missing === 'ar' ? __('Arabic name missing') : __('English name missing') }}</span>
                                @else
                                    <bdi>{{ $option->label(\App\Support\Locales::other()) }}</bdi>
                                @endif
                                @if ($types)<span aria-hidden="true">·</span><span>{{ $uses[$option->usableFor()] }}</span>@endif
                                @if ($managed && $count > 0)<span aria-hidden="true">·</span><span>{{ trans_choice('Used once|Used :count times', $count) }}</span>@endif
                                @if ($option->isHidden())<span aria-hidden="true">·</span><span class="font-semibold text-fg">{{ __('Hidden') }}</span>@endif
                            </p>
                            @if ($subtypes)
                                <a href="{{ route('admin.options.show', [OptionList::ServiceSubtype->value, $option->value]) }}" wire:navigate class="inline-flex min-h-11 items-center gap-1 text-[13px] font-semibold underline-offset-2 hover:underline" data-test="subtypes">
                                    {{ trans_choice(':count kind|:count kinds', $subtypes[$option->value] ?? 0) }}<x-icon name="forward" :size="14" class="text-muted" />
                                </a>
                            @endif
                        </div>

                        <div class="flex items-center max-sm:w-full max-sm:justify-end">
                            @if ($managed)
                                <button type="button" wire:click="shift({{ $option->id }}, -1)" class="{{ $action }}" @disabled($loop->first) aria-label="{{ __('Move :name up', ['name' => $label]) }}" data-test="up"><x-icon name="arrow-down" :size="18" class="rotate-180" /></button>
                                <button type="button" wire:click="shift({{ $option->id }}, 1)" class="{{ $action }}" @disabled($loop->last) aria-label="{{ __('Move :name down', ['name' => $label]) }}" data-test="down"><x-icon name="arrow-down" :size="18" /></button>
                                @if ($option->isHidden() || $canHide)
                                    <button type="button" wire:click="toggle({{ $option->id }})" class="{{ $action }}" aria-label="{{ $option->isHidden() ? __('Show :name', ['name' => $label]) : __('Hide :name', ['name' => $label]) }}" title="{{ $option->isHidden() ? __('Show :name', ['name' => $label]) : __('Hide :name', ['name' => $label]) }}" data-test="toggle"><x-icon :name="$option->isHidden() ? 'eye-off' : 'eye'" :size="18" /></button>
                                @endif
                                @if ($canHide && $count === 0)
                                    <button type="button" wire:click="confirmDelete({{ $option->id }})" class="{{ $action }}" aria-label="{{ __('Delete :name', ['name' => $label]) }}" title="{{ __('Delete') }}" data-test="delete"><x-icon name="trash" :size="18" /></button>
                                @endif
                            @endif
                            <x-button size="sm" variant="link" wire:click="edit({{ $option->id }})" aria-label="{{ __('Edit :name', ['name' => $label]) }}" data-test="edit">{{ __('Edit') }}</x-button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </x-pages::settings.layout>

    <flux:modal name="option-form" :closable="false" class="w-[calc(100vw-2.5rem)] max-w-md">
        <form wire:submit="save" class="flex flex-col gap-5 leading-[normal]" data-test="option-form">
            <h2 class="pt-1 text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ $editing ? __('Edit option') : __('Add option') }}</h2>

            <flux:input wire:model="name_en" :label="__('English name')" dir="ltr" lang="en" maxlength="80" autocomplete="off" data-test="name-en" />
            <flux:input wire:model="name_ar" :label="__('Arabic name')" dir="rtl" lang="ar" maxlength="80" autocomplete="off" data-test="name-ar" />

            @if ($types)
                <div class="grid grid-cols-2 gap-3">
                    <flux:input wire:model="plural_en" :label="__('English plural')" dir="ltr" lang="en" maxlength="80" autocomplete="off" />
                    <flux:input wire:model="plural_ar" :label="__('Arabic plural')" dir="rtl" lang="ar" maxlength="80" autocomplete="off" />
                </div>
                <p class="-mt-3 text-[13px] leading-relaxed text-muted">{{ __('Optional. The name of the filter on the home page.') }}</p>

                <flux:radio.group wire:model="use" :label="__('Where it can be used')" data-test="use">
                    @foreach ($offered as $value => $text)
                        <flux:radio :value="$value" :label="$text" />
                    @endforeach
                </flux:radio.group>
            @endif

            @if ($list === OptionList::Region)
                <x-picker wire:model="group" :label="__('Governorate')" :placeholder="__('Choose a governorate')" data-test="group"
                          :options="array_map(fn (Governorate $g) => ['value' => $g->value, 'label' => $g->label()], Governorate::cases())" />
            @endif

            <div class="flex items-center gap-2">
                <x-button type="submit" class="flex-1" data-test="save">{{ __('Save') }}</x-button>
                <flux:modal.close><x-button variant="link">{{ __('Cancel') }}</x-button></flux:modal.close>
            </div>
        </form>
    </flux:modal>

    @if ($managed)
        <flux:modal name="delete-option" :closable="false" class="w-[calc(100vw-2.5rem)] max-w-sm">
            <div class="flex flex-col gap-5 leading-[normal]">
                <div class="flex flex-col gap-2 pt-1.5">
                    <h2 class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Delete this option?') }}</h2>
                    <p class="text-[14px] leading-relaxed text-muted">{{ __('Nothing uses it. This cannot be undone.') }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <flux:modal.close><x-button variant="link">{{ __('Cancel') }}</x-button></flux:modal.close>
                    <x-button icon="trash" wire:click="delete" class="flex-1" data-test="confirm-delete">{{ __('Delete') }}</x-button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
