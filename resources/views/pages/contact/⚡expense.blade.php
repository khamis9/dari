<?php

use App\Models\Charge;
use App\Models\Expense;
use App\Models\Property;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| One of a building's expenses, for its owners' union responsible while its accounts are open to them: read only, with
| each unit's share. An expense of one unit alone (a yearly fee, a repair) is a 404, like any other building's.
*/
new #[Title('Expense')] class extends Component {
    public Property $building;
    public Expense $expense;

    public function mount(Property $building, Expense $expense): void
    {
        $this->building = $building;
        $this->expense = $expense;

        $this->hydrate();
    }

    /** Asked again on every request. */
    public function hydrate(): void
    {
        $this->authorize('viewAccounts', $this->building);
        abort_unless($this->expense->property_id === $this->building->id, 404);
    }

    #[Computed]
    public function charges()
    {
        return $this->expense->charges()
            ->with('property:id,name,type,floor,building_id,owner_id', 'property.owner:id,name')
            ->get()
            ->sortBy([fn (Charge $a, Charge $b) => [$a->property->floor, $a->property->name] <=> [$b->property->floor, $b->property->name]])
            ->values();
    }
}; ?>

@php($back = route('contact.buildings.show', ['building' => $building->id, 'tab' => 'expenses']))

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="$building->name"
               :crumbs="[[__('My buildings'), route('contact.home')], [$building->name, $back], [$expense->displayTitle(), null]]" />

    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:items-start lg:gap-5 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <div class="flex flex-col gap-[18px]">
            <header class="flex items-center gap-3.5">
                <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                    <x-icon name="receipt" :size="26" :stroke="1.8" />
                </span>
                <div class="min-w-0">
                    <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $expense->displayTitle() }}</bdi></h1>
                    <p class="mt-[3px] text-[13.5px] text-muted">{{ $expense->expense_date->translatedFormat('j F Y') }}</p>
                </div>
            </header>

            <section class="rounded-[22px] bg-surface p-5 shadow-raised">
                <p class="text-[13px] font-medium text-muted">{{ __('Total') }}</p>
                <p class="mt-1 font-latin text-[38px] font-extrabold tracking-[-1.2px]" data-test="expense-total">
                    <x-amount :cents="$expense->amount_cents" cents-class="text-[22px]" />
                </p>
                <div class="mt-4 flex items-center justify-between gap-3 border-t border-line pt-4">
                    <p class="text-[14px] text-muted">{{ __('Split') }}</p>
                    <p class="text-[15px] font-bold" data-test="split-mode">{{ $expense->split_mode->label() }}</p>
                </div>
                <p class="mt-1 text-[13px] leading-relaxed text-muted">{{ $expense->isManual() ? __('Each unit was charged the amount typed for it.') : __('The amount is split across the building’s units by area.') }}</p>
                @if ($expense->notes)
                    <p class="mt-4 border-t border-line pt-4 text-[14px] leading-relaxed whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $expense->notes }}</p>
                @endif
            </section>
        </div>

        <section class="flex flex-col gap-2.5">
            <h2 class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Share per unit') }}</h2>
            <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                @foreach ($this->charges as $charge)
                    <li wire:key="charge-{{ $charge->id }}" class="flex items-center gap-3 py-3">
                        <x-unit-tile :number="$charge->property->name" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $charge->property->owner?->name ?? __('No client') }}</bdi></p>
                            <p class="mt-0.5 text-[12.5px] text-muted">{{ collect([
                                $charge->property->floor !== null ? __('Floor :floor', ['floor' => $charge->property->floor]) : null,
                            ])->filter()->implode(' · ') }}@if (! $expense->isManual() && $charge->area !== null)@if ($charge->property->floor !== null) · @endif<bdi dir="ltr">{{ Property::displayArea($charge->area) }} m²</bdi>@endif</p>
                        </div>
                        <p class="shrink-0 font-latin text-[15px] font-bold"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></p>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</div>
