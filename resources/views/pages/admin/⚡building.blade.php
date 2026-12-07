<?php

use App\Models\Apartment;
use App\Models\Building;
use App\Models\Payment;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Building')] class extends Component {
    public Building $building;

    #[Computed]
    public function apartments()
    {
        return $this->building->apartments()
            ->with('owner:id,name')
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->orderBy('floor')->orderBy('number')
            ->get();
    }

    #[Computed]
    public function expenses()
    {
        return $this->building->expenses()->orderByDesc('expense_date')->orderByDesc('id')->get();
    }

    #[Computed]
    public function payments()
    {
        return Payment::query()
            ->whereIn('apartment_id', $this->building->apartments()->select('id'))
            ->with('apartment:id,number')
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->limit(20)
            ->get();
    }

    #[Computed]
    public function announcements()
    {
        return $this->building->announcements()->orderByDesc('announcement_date')->orderByDesc('id')->get();
    }

    #[Computed]
    public function totalArea(): string
    {
        return Apartment::formatArea($this->apartments->sum(fn (Apartment $a) => (float) $a->area));
    }
}; ?>

<section class="mx-auto w-full max-w-3xl space-y-8">
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3">
            <flux:button variant="subtle" icon="chevron-left" class="-ms-3 rtl:[&_svg]:-scale-x-100" :href="route('admin.home')" wire:navigate>
                {{ __('Buildings') }}
            </flux:button>
            <flux:button icon="pencil-square" :href="route('admin.buildings.edit', $building)" wire:navigate>
                {{ __('Edit') }}
            </flux:button>
        </div>

        <div class="surface-card overflow-hidden">
            <div class="relative isolate flex aspect-[16/10] flex-col justify-end bg-brand-900">
                <x-building-photo :building="$building" class="absolute inset-0 -z-10 size-full" />
                <div class="absolute inset-0 -z-10 bg-linear-to-t from-brand-950/90 via-brand-950/30 via-50% to-transparent" aria-hidden="true"></div>
                <flux:heading size="xl" level="1" class="p-4 text-2xl! leading-tight font-semibold text-white! wrap-anywhere">
                    <bdi>{{ $building->name }}</bdi>
                </flux:heading>
            </div>
            @if ($building->address || $building->notes)
                <div class="space-y-2 p-4">
                    @if ($building->address)
                        <flux:text class="flex items-start gap-1.5 wrap-anywhere">
                            <flux:icon.map-pin variant="micro" class="mt-1 shrink-0 text-brand-600 dark:text-brand-300" />
                            <span class="min-w-0 flex-1"><bdi>{{ $building->address }}</bdi></span>
                        </flux:text>
                    @endif
                    @if ($building->notes)
                        <flux:text class="whitespace-pre-line wrap-anywhere" dir="auto">{{ $building->notes }}</flux:text>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <section class="space-y-3">
        <x-section-heading icon="home" :title="__('Apartments')"
            :subtitle="$this->apartments->isNotEmpty() ? __('Total area: :area m²', ['area' => $this->totalArea]) : null">
            <flux:button size="sm" icon="plus" :href="route('admin.apartments.create', $building)" wire:navigate>
                {{ __('Add apartment') }}
            </flux:button>
        </x-section-heading>

        @if ($this->apartments->isEmpty())
            <x-empty-state icon="home">{{ __('Nothing here yet.') }}</x-empty-state>
        @else
            <ul class="list-card">
                @foreach ($this->apartments as $apt)
                    <li wire:key="apartment-{{ $apt->id }}">
                        <a href="{{ route('admin.apartments.show', $apt) }}" wire:navigate
                           class="pressable-row flex min-h-16 items-center gap-3 px-4 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="text-[1.0625rem] font-semibold wrap-anywhere"><bdi>{{ $apt->number }}</bdi></div>
                                <flux:text size="sm" class="wrap-anywhere">
                                    @if ($apt->floor !== null){{ __('Floor :floor', ['floor' => $apt->floor]) }} · @endif{{ __(':area m²', ['area' => \App\Models\Apartment::formatArea($apt->area)]) }}
                                </flux:text>
                                <flux:text size="sm" class="wrap-anywhere">
                                    <bdi>{{ $apt->owner?->name ?? __('No owner') }}</bdi>
                                </flux:text>
                            </div>
                            <x-balance :cents="$apt->balanceCents()" class="shrink-0 text-end" />
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-3">
        <x-section-heading icon="receipt-percent" :title="__('Expenses')">
            @if ($this->apartments->isNotEmpty())
                <flux:button size="sm" variant="primary" color="amber" icon="plus" :href="route('admin.expenses.create', $building)" wire:navigate>
                    {{ __('Add expense') }}
                </flux:button>
            @endif
        </x-section-heading>

        @if ($this->apartments->isEmpty())
            <x-empty-state icon="receipt-percent">{{ __('Add apartments to this building first. Expenses are split across its apartments by area.') }}</x-empty-state>
        @elseif ($this->expenses->isEmpty())
            <x-empty-state icon="receipt-percent">{{ __('Nothing here yet.') }}</x-empty-state>
        @else
            <ul class="list-card">
                @foreach ($this->expenses as $expense)
                    <li wire:key="expense-{{ $expense->id }}">
                        <a href="{{ route('admin.expenses.show', $expense) }}" wire:navigate
                           class="pressable-row flex min-h-14 items-center gap-3 px-4 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium wrap-anywhere"><bdi>{{ $expense->title }}</bdi></div>
                                <flux:text size="sm">{{ $expense->expense_date->translatedFormat('j M Y') }}</flux:text>
                            </div>
                            <div class="shrink-0 font-semibold tabular-nums"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-3">
        <x-section-heading icon="banknotes" :title="__('Payments')" />

        @if ($this->payments->isEmpty())
            <x-empty-state icon="banknotes">{{ __('Nothing here yet.') }}</x-empty-state>
        @else
            <ul class="list-card">
                @foreach ($this->payments as $payment)
                    <li wire:key="payment-{{ $payment->id }}">
                        <a href="{{ route('admin.apartments.show', $payment->apartment_id) }}" wire:navigate
                           class="pressable-row flex min-h-14 items-center gap-3 px-4 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium wrap-anywhere">{{ __('Apartment') }} <bdi>{{ $payment->apartment->number }}</bdi></div>
                                <flux:text size="sm">{{ $payment->payment_date->translatedFormat('j M Y') }}</flux:text>
                            </div>
                            <div class="shrink-0 font-semibold tabular-nums text-paid"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-3">
        <x-section-heading icon="megaphone" :title="__('Announcements')">
            <flux:button size="sm" icon="plus" :href="route('admin.announcements.create', $building)" wire:navigate>
                {{ __('Add announcement') }}
            </flux:button>
        </x-section-heading>

        @if ($this->announcements->isEmpty())
            <x-empty-state icon="megaphone">{{ __('Nothing here yet.') }}</x-empty-state>
        @else
            <ul class="list-card">
                @foreach ($this->announcements as $announcement)
                    <li wire:key="announcement-{{ $announcement->id }}">
                        <a href="{{ route('admin.announcements.edit', $announcement) }}" wire:navigate
                           class="pressable-row flex min-h-14 items-center gap-3 px-4 py-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium wrap-anywhere"><bdi>{{ $announcement->title }}</bdi></div>
                                <flux:text size="sm">{{ $announcement->announcement_date->translatedFormat('j M Y') }}</flux:text>
                            </div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
