<?php

use App\Models\Apartment;
use App\Models\Charge;
use App\Models\Expense;
use App\Support\Money;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Expense')] class extends Component {
    public Apartment $apartment;
    public Expense $expense;
    public Charge $charge;

    public function mount(Apartment $apartment, Expense $expense): void
    {
        // Only the owner's own apartment (404 otherwise), and only an expense that was charged to it.
        $this->authorize('view', $apartment);

        $this->charge = $apartment->charges()->where('expense_id', $expense->id)->firstOrFail()
            ->setRelation('apartment', $apartment)->setRelation('expense', $expense);
        $this->authorize('view', $this->charge);
        $this->apartment = $apartment->load('building:id,name');
        $this->expense = $expense;
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('owner.apartments.show', $apartment)" :label="__('Apartment').' '.$apartment->number"
               :crumbs="[[__('Home'), route('owner.home')], [$apartment->building->name.' · '.__('Apartment').' '.$apartment->number, route('owner.apartments.show', $apartment)], [$expense->title, null]]" />

    <div class="flex flex-col gap-[18px] pt-1">
        <section class="flex items-center gap-3.5">
            <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                <x-icon name="receipt" :size="26" :stroke="1.8" />
            </span>
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $expense->title }}</bdi></h1>
                <p class="mt-[3px] text-[13.5px] text-muted">{{ $expense->expense_date->translatedFormat('j F Y') }} · <bdi>{{ $apartment->building->name }}</bdi></p>
            </div>
        </section>

        <section class="rounded-[22px] bg-surface p-5 shadow-raised">
            <p class="text-[13px] font-medium text-muted">{{ __('Your share') }}</p>
            <p class="mt-1 font-latin text-[38px] font-extrabold tracking-[-1.2px]">
                <x-amount :cents="$charge->amount_cents" cents-class="text-[22px]" />
            </p>

            <div class="mt-4 flex items-center justify-between gap-3 border-t border-line pt-4">
                <p class="text-[14px] text-muted">{{ __('Building total') }}</p>
                <p class="font-latin text-[16px] font-bold"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></p>
            </div>

            <div class="mt-4 flex items-center justify-between gap-3 border-t border-line pt-4">
                <p class="text-[14px] text-muted">{{ __('Split') }}</p>
                <p class="text-[15px] font-bold" data-test="split-mode">{{ $expense->split_mode->label() }}</p>
            </div>

            {{-- How the share came about: the apartment's area against the building's total when the expense was split.
                 A manual share was typed in, so there is nothing to explain. --}}
            @if (! $expense->isManual() && $charge->area !== null && (float) $expense->total_area > 0)
                @php($percent = rtrim(rtrim(number_format($charge->areaPercent(), 1, '.', ''), '0'), '.'))
                <div class="mt-4 border-t border-line pt-4">
                    <p class="text-[14px] text-muted">{{ __('How your share was calculated') }}</p>
                    <p class="mt-1 text-[15px] font-semibold" data-share-calculation>
                        {!! __(':area m² of :total m² (:percent)', [
                            'area' => '<bdi dir="ltr" class="font-latin">'.e(Apartment::displayArea($charge->area)).'</bdi>',
                            'total' => '<bdi dir="ltr" class="font-latin">'.e(Apartment::displayArea($expense->total_area)).'</bdi>',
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
