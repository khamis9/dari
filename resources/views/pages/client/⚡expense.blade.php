<?php

use App\Models\Charge;
use App\Models\Expense;
use App\Models\Property;
use App\Support\Money;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Expense')] class extends Component {
    public Property $property;
    public Expense $expense;
    public Charge $charge;

    public function mount(Property $property, Expense $expense): void
    {
        // Only the client's own property (404 otherwise), and only an expense that was charged to it.
        $this->authorize('view', $property);

        $this->charge = $property->charges()->where('expense_id', $expense->id)->firstOrFail()
            ->setRelation('property', $property)->setRelation('expense', $expense);
        $this->authorize('view', $this->charge);
        $this->property = $property->load('building:id,name');
        $this->expense = $expense->load('property:id,type,building_id');
    }
}; ?>

@php($direct = $expense->isDirect())

<div class="leading-[normal]">
    <x-top-bar :back="route('client.properties.show', $property)" :label="$property->isUnit() ? $property->label() : $property->name"
               :crumbs="[[__('Home'), route('client.home')], [$property->fullLabel(), route('client.properties.show', $property)], [$expense->displayTitle(), null]]" />

    <div class="flex flex-col gap-[18px] pt-1">
        <section class="flex items-center gap-3.5">
            <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                <x-icon name="receipt" :size="26" :stroke="1.8" />
            </span>
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $expense->displayTitle() }}</bdi></h1>
                <p class="mt-[3px] text-[13.5px] text-muted">{{ $expense->expense_date->translatedFormat('j F Y') }} · <bdi>{{ $property->isUnit() ? $property->building->name : $property->name }}</bdi></p>
            </div>
        </section>

        <section class="rounded-[22px] bg-surface p-5 shadow-raised">
            <p class="text-[13px] font-medium text-muted">{{ $direct ? __('Amount') : __('Your share') }}</p>
            <p class="mt-1 font-latin text-[38px] font-extrabold tracking-[-1.2px]">
                <x-amount :cents="$charge->amount_cents" cents-class="text-[22px]" />
            </p>

            {{-- Charged to this property in full (a standalone property's expense, a yearly fee): nothing was split. --}}
            @unless ($direct)
                <div class="mt-4 flex items-center justify-between gap-3 border-t border-line pt-4">
                    <p class="text-[14px] text-muted">{{ __('Building total') }}</p>
                    <p class="font-latin text-[16px] font-bold"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></p>
                </div>

                <div class="mt-4 flex items-center justify-between gap-3 border-t border-line pt-4">
                    <p class="text-[14px] text-muted">{{ __('Split') }}</p>
                    <p class="text-[15px] font-bold" data-test="split-mode">{{ $expense->split_mode->label() }}</p>
                </div>
            @endunless

            {{-- How the share came about: the unit's area against the building's total when the expense was split.
                 A manual share was typed in, so there is nothing to explain. --}}
            @if (! $direct && ! $expense->isManual() && $charge->area !== null && (float) $expense->total_area > 0)
                @php($percent = rtrim(rtrim(number_format($charge->areaPercent(), 1, '.', ''), '0'), '.'))
                <div class="mt-4 border-t border-line pt-4">
                    <p class="text-[14px] text-muted">{{ __('How your share was calculated') }}</p>
                    <p class="mt-1 text-[15px] font-semibold" data-share-calculation>
                        {!! __(':area m² of :total m² (:percent)', [
                            'area' => '<bdi dir="ltr" class="font-latin">'.e(Property::displayArea($charge->area)).'</bdi>',
                            'total' => '<bdi dir="ltr" class="font-latin">'.e(Property::displayArea($expense->total_area)).'</bdi>',
                            'percent' => '<bdi dir="ltr" class="font-latin">'.e($percent).'%</bdi>',
                        ]) !!}
                    </p>
                </div>
            @endif

            @if ($expense->notes)
                <p class="mt-4 border-t border-line pt-4 text-[14px] leading-relaxed whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $expense->notes }}</p>
            @endif
        </section>
    </div>
</div>
