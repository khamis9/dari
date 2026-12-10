<?php

use App\Models\Building;
use App\Support\AdminSummary;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Buildings')] class extends Component {
    public function mount(): void
    {
        $this->authorize('viewAny', Building::class);
    }

    #[Computed]
    public function buildings()
    {
        return Building::withCount('apartments')->orderBy('name')->get();
    }

    #[Computed]
    public function summary(): AdminSummary
    {
        return AdminSummary::make();
    }
}; ?>

@php($summary = $this->summary)

<div class="flex flex-col gap-[22px] leading-[normal] lg:gap-6">
    <x-greeting class="lg:hidden" />
    <x-greeting desktop class="max-lg:hidden" />

    {{-- Desktop: the summary figures in a row of cards, the first one black with the logo watermark. --}}
    <section class="grid grid-cols-2 gap-4 max-lg:hidden xl:grid-cols-4" aria-label="{{ __('Summary') }}" data-test="summary-desktop">
        <div class="relative isolate overflow-hidden rounded-[20px] bg-ink p-5 text-on-ink ring-1 ring-ink-edge">
            <img src="/brand/dari/dari-mark-white.svg" alt="" aria-hidden="true" class="pointer-events-none absolute -end-[18px] -top-3 -z-10 h-auto w-[120px] opacity-35 select-none">
            <p class="text-[13px] text-on-ink-muted">{{ __('Outstanding across buildings') }}</p>
            <p class="mt-2 font-latin text-[32px] font-extrabold tracking-[-1px]">
                <x-amount :cents="$summary->outstandingCents" cents-class="text-[20px] text-on-ink-muted" />
            </p>
        </div>
        <div class="rounded-[20px] bg-surface p-5 shadow-hairline">
            <p class="text-[13px] text-muted">{{ __('Collected in :month', ['month' => $summary->month->translatedFormat('F')]) }}</p>
            <p class="mt-2 font-latin text-[32px] font-extrabold tracking-[-1px]">
                <x-amount :cents="$summary->collectedThisMonthCents" cents-class="text-[20px] text-muted" />
            </p>
        </div>
        <div class="rounded-[20px] bg-surface p-5 shadow-hairline">
            <p class="text-[13px] text-muted">{{ __('Apartments owing') }}</p>
            <p class="mt-2 flex items-baseline gap-1.5 text-[32px] font-extrabold tracking-[-1px]">
                <span @class(['font-latin', 'text-owes' => $summary->apartmentsOwing > 0])>{{ $summary->apartmentsOwing }}</span>
                <span class="text-[18px] font-semibold tracking-normal text-muted">{{ __('of :total', ['total' => $summary->apartmentsTotal]) }}</span>
            </p>
        </div>
        <div class="rounded-[20px] bg-surface p-5 shadow-hairline">
            <p class="text-[13px] text-muted">{{ __('Buildings managed') }}</p>
            <p class="mt-2 font-latin text-[32px] font-extrabold tracking-[-1px]">{{ $this->buildings->count() }}</p>
        </div>
    </section>

    {{-- Summary card: black, the logo as a watermark cut off by the top end corner. --}}
    <section class="relative isolate overflow-hidden rounded-[22px] bg-ink p-5 text-on-ink ring-1 ring-ink-edge lg:hidden" aria-labelledby="summary-outstanding" data-test="summary">
        <img src="/brand/dari/dari-mark-white.svg" alt="" aria-hidden="true" class="pointer-events-none absolute -end-[22px] -top-[16px] -z-10 h-auto w-32 opacity-45 select-none">
        <p id="summary-outstanding" class="text-[13px] font-medium text-on-ink-muted">{{ __('Outstanding across buildings') }}</p>
        <p class="mt-1.5 font-latin text-[36px] font-extrabold tracking-[-1px]">
            <x-amount :cents="$summary->outstandingCents" cents-class="text-[22px] text-on-ink-muted" />
        </p>
        <div class="mt-4 grid grid-cols-2 gap-3 border-t border-gold/30 pt-3.5">
            <div>
                <p class="text-[12px] text-on-ink-muted">{{ __('Collected in :month', ['month' => $summary->month->translatedFormat('F')]) }}</p>
                <p class="mt-0.5 font-latin text-[17px] font-bold text-gold"><bdi dir="ltr">{{ \App\Support\Money::format($summary->collectedThisMonthCents) }}</bdi></p>
            </div>
            <div>
                <p class="text-[12px] text-on-ink-muted">{{ __('Apartments owing') }}</p>
                <p class="mt-0.5 text-[17px] font-bold text-gold">{{ __(':owing of :total', ['owing' => $summary->apartmentsOwing, 'total' => $summary->apartmentsTotal]) }}</p>
            </div>
        </div>
    </section>

    <section class="flex flex-col gap-3.5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3] lg:text-[20px]">{{ __('Your buildings') }}</h2>
            <x-button size="sm" icon="plus" :icon-stroke="2.2" icon-class="text-white lg:text-gold" :href="route('admin.buildings.create')" aria-label="{{ __('Add building') }}">
                <span class="lg:hidden">{{ __('Add') }}</span><span class="max-lg:hidden">{{ __('Add building') }}</span>
            </x-button>
        </div>

        @if ($this->buildings->isEmpty())
            <x-empty-state icon="buildings">{{ __('No buildings yet.') }}</x-empty-state>
        @else
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-3 lg:gap-4 xl:grid-cols-4">
                @foreach ($this->buildings as $building)
                    @php($due = $summary->dueFor($building->id))
                    <a href="{{ route('admin.buildings.show', $building) }}" wire:navigate wire:key="building-{{ $building->id }}"
                       class="pressable flex min-w-0 flex-col overflow-hidden rounded-[18px] bg-surface shadow-card">
                        <x-building-photo :building="$building" class="aspect-square w-full lg:aspect-auto lg:h-[150px]" />
                        <div class="flex flex-col gap-2 px-3 pt-3 pb-3.5 lg:px-4 lg:pt-3.5 lg:pb-4">
                            <div class="min-w-0">
                                <p class="line-clamp-2 text-[15px] leading-[1.25] font-bold wrap-anywhere" dir="auto">{{ $building->name }}</p>
                                <p class="mt-0.5 line-clamp-2 text-[12.5px] text-muted wrap-anywhere">
                                    @if ($building->address)<bdi>{{ $building->address }}</bdi> · @endif{{ trans_choice(':count apt|:count apts', $building->apartments_count) }}
                                </p>
                            </div>
                            @if ($due > 0)
                                <x-status-chip owes class="self-start">
                                    {!! __(':amount due', ['amount' => '<bdi dir="ltr" class="font-latin">'.e(\App\Support\Money::compact($due)).'</bdi>']) !!}
                                </x-status-chip>
                            @else
                                <x-status-chip class="self-start">{{ __('All settled') }}</x-status-chip>
                            @endif
                        </div>
                    </a>
                @endforeach

                {{-- Desktop: one more tile at the end of the grid to add a building. --}}
                <a href="{{ route('admin.buildings.create') }}" wire:navigate aria-hidden="true" tabindex="-1"
                   class="flex min-h-[230px] flex-col items-center justify-center gap-2 rounded-[18px] border-[1.5px] border-dashed border-zinc-300 text-[14px] font-semibold text-muted transition-colors hover:border-fg/40 hover:text-fg max-lg:hidden dark:border-zinc-600">
                    <x-icon name="plus" :size="26" :stroke="1.8" />
                    {{ __('Add building') }}
                </a>
            </div>
        @endif
    </section>
</div>
