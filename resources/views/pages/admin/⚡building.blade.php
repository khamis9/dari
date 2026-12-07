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

<section class="space-y-8">
    <x-page-header :title="$building->name" :breadcrumbs="[[__('Buildings'), route('admin.home')], [$building->name, null]]">
        @if ($building->address)
            <x-slot:description>
                <span class="flex items-start gap-1.5">
                    <flux:icon.map-pin variant="micro" class="mt-1 shrink-0 text-caramel-ink" />
                    <span class="min-w-0 flex-1"><bdi>{{ $building->address }}</bdi></span>
                </span>
            </x-slot:description>
        @endif
        <flux:button icon="pencil-square" :href="route('admin.buildings.edit', $building)" wire:navigate>
            {{ __('Edit') }}
        </flux:button>
    </x-page-header>

    @if ($building->photoUrl() || $building->notes)
        <div class="surface-card overflow-hidden">
            @if ($building->photoUrl())
                <x-building-photo :building="$building" class="aspect-[16/9] w-full" />
            @endif
            @if ($building->notes)
                <p class="p-5 text-sm whitespace-pre-line text-foreground wrap-anywhere" dir="auto">{{ $building->notes }}</p>
            @endif
        </div>
    @endif

    <section class="space-y-4">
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
                                <div class="text-[0.9375rem] font-semibold text-foreground wrap-anywhere"><bdi>{{ $apt->number }}</bdi></div>
                                <flux:text size="sm" class="wrap-anywhere">
                                    @if ($apt->floor !== null){{ __('Floor :floor', ['floor' => $apt->floor]) }} · @endif{{ __(':area m²', ['area' => \App\Models\Apartment::formatArea($apt->area)]) }}
                                </flux:text>
                                <flux:text size="sm" class="wrap-anywhere">
                                    <bdi>{{ $apt->owner?->name ?? __('No owner') }}</bdi>
                                </flux:text>
                            </div>
                            <x-balance :cents="$apt->balanceCents()" class="shrink-0 text-end" />
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-muted-foreground/60 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-4">
        <x-section-heading icon="receipt-percent" :title="__('Expenses')">
            @if ($this->apartments->isNotEmpty())
                <flux:button size="sm" variant="primary" icon="plus" :href="route('admin.expenses.create', $building)" wire:navigate>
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
                                <div class="text-[0.9375rem] font-medium text-foreground wrap-anywhere"><bdi>{{ $expense->title }}</bdi></div>
                                <flux:text size="sm">{{ $expense->expense_date->translatedFormat('j M Y') }}</flux:text>
                            </div>
                            <div class="shrink-0 font-semibold tabular-nums"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-muted-foreground/60 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-4">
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
                                <div class="text-[0.9375rem] font-medium text-foreground wrap-anywhere">{{ __('Apartment') }} <bdi>{{ $payment->apartment->number }}</bdi></div>
                                <flux:text size="sm">{{ $payment->payment_date->translatedFormat('j M Y') }}</flux:text>
                            </div>
                            <div class="shrink-0 font-semibold tabular-nums text-success"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-muted-foreground/60 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-4">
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
                                <div class="text-[0.9375rem] font-medium text-foreground wrap-anywhere"><bdi>{{ $announcement->title }}</bdi></div>
                                <flux:text size="sm">{{ $announcement->announcement_date->translatedFormat('j M Y') }}</flux:text>
                            </div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-muted-foreground/60 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
