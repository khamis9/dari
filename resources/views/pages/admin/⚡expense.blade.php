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

        $this->expense->load('building:id,name');
    }

    #[Computed]
    public function charges()
    {
        return $this->expense->charges()
            ->with('apartment:id,number,floor,owner_id', 'apartment.owner:id,name')
            ->get()
            ->sortBy([fn (Charge $a, Charge $b) => [$a->apartment->floor, $a->apartment->number] <=> [$b->apartment->floor, $b->apartment->number]])
            ->values();
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.buildings.show', ['building' => $expense->building_id, 'tab' => 'expenses'])" :label="$expense->building->name"
               :crumbs="[[__('Buildings'), route('admin.home')], [$expense->building->name, route('admin.buildings.show', ['building' => $expense->building_id, 'tab' => 'expenses'])], [$expense->title, null]]">
        <x-button variant="link" size="sm" :href="route('admin.expenses.edit', $expense)">{{ __('Edit') }}</x-button>
    </x-top-bar>

    {{-- Desktop: the title with Edit, then the total beside the share of each apartment. --}}
    <x-page-header :title="$expense->title" :description="$expense->expense_date->translatedFormat('j F Y')" class="mb-5 max-lg:hidden">
        <x-button variant="link" size="sm" :href="route('admin.expenses.edit', $expense)">{{ __('Edit') }}</x-button>
    </x-page-header>

    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <section class="flex items-center gap-3.5 lg:hidden">
            <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                <x-icon name="receipt" :size="26" :stroke="1.8" />
            </span>
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $expense->title }}</bdi></h1>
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
                <p class="text-[15px] font-bold" data-test="split-mode">{{ $expense->split_mode->label() }}</p>
            </div>
            <p class="mt-1 text-[13px] leading-relaxed text-muted">
                {{ $expense->isManual() ? __('Each apartment was charged the amount typed for it.') : __('The amount is split across the building’s apartments by area.') }}
            </p>

            @if ($expense->notes)
                <p class="mt-4 border-t border-line pt-4 text-[14px] leading-relaxed whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $expense->notes }}</p>
            @endif
        </section>

        <section class="flex flex-col gap-2.5">
            <h2 class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Share per apartment') }}</h2>

            <x-data-table sort="unit" :search="__('Search apartment or owner')" :label="__('Share per apartment')" class="max-lg:hidden">
                <x-slot:head>
                    <x-th key="unit">{{ __('Unit') }}</x-th>
                    <x-th key="owner">{{ __('Owner') }}</x-th>
                    <x-th key="floor">{{ __('Floor') }}</x-th>
                    @unless ($expense->isManual())
                        <x-th key="area">{{ __('Area') }}</x-th>
                    @endunless
                    <x-th key="share" end>{{ __('Share (of an expense)') }}</x-th>
                </x-slot:head>
                @foreach ($this->charges as $charge)
                    <x-tr wire:key="charge-row-{{ $charge->id }}"
                          :search="implode(' ', [$charge->apartment->number, $charge->apartment->owner?->name])"
                          :sort="['unit' => $charge->apartment->number, 'owner' => $charge->apartment->owner?->name, 'floor' => $charge->apartment->floor, 'area' => $charge->area !== null ? (float) $charge->area : null, 'share' => $charge->amount_cents]">
                        <td><x-unit-tile variant="sm" :number="$charge->apartment->number" /></td>
                        <td class="font-semibold"><bdi>{{ $charge->apartment->owner?->name ?? __('No owner') }}</bdi></td>
                        <td class="text-fg-2">{{ $charge->apartment->floor ?? '—' }}</td>
                        @unless ($expense->isManual())
                            <td class="text-fg-2">@if ($charge->area !== null)<bdi dir="ltr" class="font-latin">{{ \App\Models\Apartment::displayArea($charge->area) }} m²</bdi>@endif</td>
                        @endunless
                        <td class="text-end font-latin font-bold"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></td>
                    </x-tr>
                @endforeach
            </x-data-table>

            <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                @foreach ($this->charges as $charge)
                    <li wire:key="charge-{{ $charge->id }}" class="flex items-center gap-3 py-3">
                        <x-unit-tile :number="$charge->apartment->number" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $charge->apartment->owner?->name ?? __('No owner') }}</bdi></p>
                            @if ($charge->apartment->floor !== null)
                                <p class="mt-0.5 text-[12.5px] text-muted">{{ __('Floor :floor', ['floor' => $charge->apartment->floor]) }}</p>
                            @endif
                        </div>
                        <p class="shrink-0 font-latin text-[15px] font-bold"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></p>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</div>
