<?php

use App\Models\Charge;
use App\Models\Expense;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Expense')] class extends Component {
    public Expense $expense;

    public function mount(): void
    {
        $this->authorize('view', $this->expense);

        $this->expense->load('property.building:id,name');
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

@php
    $property = $expense->property;
    $direct = $expense->isDirect();
    $back = $direct ? route('admin.properties.show', $property) : route('admin.buildings.show', ['building' => $property->id, 'tab' => 'expenses']);
    $crumbs = [[__('Properties'), route('admin.home')], ...($property->building ? [[$property->building->name, route('admin.buildings.show', $property->building)]] : []), [$property->isUnit() ? $property->label() : $property->name, $back], [$expense->displayTitle(), null]];
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="$property->isUnit() ? $property->label() : $property->name" :crumbs="$crumbs">
        <x-button variant="link" size="sm" :href="route('admin.expenses.edit', $expense)">{{ __('Edit') }}</x-button>
    </x-top-bar>

    {{-- Desktop: the title with Edit, then the total beside the share of each unit. --}}
    <x-page-header :title="$expense->displayTitle()" :description="$expense->expense_date->translatedFormat('j F Y')" class="mb-5 max-lg:hidden">
        <x-button variant="link" size="sm" :href="route('admin.expenses.edit', $expense)">{{ __('Edit') }}</x-button>
    </x-page-header>

    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <section class="flex items-center gap-3.5 lg:hidden">
            <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                <x-icon name="receipt" :size="26" :stroke="1.8" />
            </span>
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $expense->displayTitle() }}</bdi></h1>
                <p class="mt-[3px] text-[13.5px] text-muted">{{ $expense->expense_date->translatedFormat('j M Y') }}</p>
            </div>
        </section>

        <section class="rounded-[22px] bg-surface p-5 shadow-raised">
            <p class="text-[13px] font-medium text-muted">{{ __('Total') }}</p>
            <p class="mt-1 font-latin text-[38px] font-extrabold tracking-[-1.2px]">
                <x-amount :cents="$expense->amount_cents" cents-class="text-[22px]" />
            </p>

            <div class="mt-4 flex items-center justify-between gap-3 border-t border-line pt-4">
                <p class="text-[14px] text-muted">{{ __('Split') }}</p>
                <p class="text-[15px] font-bold" data-test="split-mode">{{ $direct ? __('Charged in full') : $expense->split_mode->label() }}</p>
            </div>
            <p class="mt-1 text-[13px] leading-relaxed text-muted">
                {{ match (true) {
                    $expense->isYearlyFee() => __('Yearly fee of :client’s contract.', ['client' => $property->owner?->name ?? __('No client')]),
                    $direct => __('The whole amount is charged to :property.', ['property' => $property->fullLabel()]),
                    $expense->isManual() => __('Each unit was charged the amount typed for it.'),
                    default => __('The amount is split across the building’s units by area.'),
                } }}
            </p>

            @if ($expense->notes)
                <p class="mt-4 border-t border-line pt-4 text-[14px] leading-relaxed whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $expense->notes }}</p>
            @endif
        </section>

        <section class="flex flex-col gap-2.5">
            <h2 class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ $direct ? __('Charged to') : __('Share per unit') }}</h2>

            <x-data-table sort="unit" :search="__('Search unit or client')" :label="__('Share per unit')" class="max-lg:hidden">
                <x-slot:head>
                    <x-th key="unit">{{ __('Unit') }}</x-th>
                    <x-th key="owner">{{ __('Client') }}</x-th>
                    <x-th key="floor">{{ __('Floor') }}</x-th>
                    @unless ($expense->isManual())
                        <x-th key="area">{{ __('Area') }}</x-th>
                    @endunless
                    <x-th key="share" end>{{ __('Share (of an expense)') }}</x-th>
                </x-slot:head>
                @foreach ($this->charges as $charge)
                    <x-tr wire:key="charge-row-{{ $charge->id }}"
                          :search="implode(' ', [$charge->property->name, $charge->property->owner?->name])"
                          :sort="['unit' => $charge->property->name, 'owner' => $charge->property->owner?->name, 'floor' => $charge->property->floor, 'area' => $charge->area !== null ? (float) $charge->area : null, 'share' => $charge->amount_cents]">
                        <td><x-unit-tile variant="sm" :number="$charge->property->name" /></td>
                        <td class="font-semibold"><bdi>{{ $charge->property->owner?->name ?? __('No client') }}</bdi></td>
                        <td class="text-fg-2">{{ $charge->property->floor ?? '—' }}</td>
                        @unless ($expense->isManual())
                            <td class="text-fg-2">@if ($charge->area !== null)<bdi dir="ltr" class="font-latin">{{ \App\Models\Property::displayArea($charge->area) }} m²</bdi>@endif</td>
                        @endunless
                        <td class="text-end font-latin font-bold"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></td>
                    </x-tr>
                @endforeach
            </x-data-table>

            <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                @foreach ($this->charges as $charge)
                    <li wire:key="charge-{{ $charge->id }}" class="flex items-center gap-3 py-3">
                        <x-unit-tile :number="$charge->property->name" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $charge->property->owner?->name ?? __('No client') }}</bdi></p>
                            @if ($charge->property->floor !== null)
                                <p class="mt-0.5 text-[12.5px] text-muted">{{ __('Floor :floor', ['floor' => $charge->property->floor]) }}</p>
                            @endif
                        </div>
                        <p class="shrink-0 font-latin text-[15px] font-bold"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></p>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</div>
