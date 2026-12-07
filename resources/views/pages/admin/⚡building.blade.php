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

<section class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex items-center justify-between gap-3">
        <flux:button variant="subtle" icon="chevron-left" class="-ms-3 rtl:[&_svg]:-scale-x-100" :href="route('admin.home')" wire:navigate>
            {{ __('Buildings') }}
        </flux:button>
        <flux:button icon="pencil-square" :href="route('admin.buildings.edit', $building)" wire:navigate>
            {{ __('Edit') }}
        </flux:button>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
        <x-building-photo :building="$building" class="aspect-video w-full" />
        <div class="space-y-2 p-4">
            <flux:heading size="xl" level="1" class="leading-tight wrap-anywhere">
                <bdi>{{ $building->name }}</bdi>
            </flux:heading>
            @if ($building->address)
                <flux:text class="flex items-start gap-1.5 wrap-anywhere">
                    <flux:icon.map-pin variant="micro" class="mt-0.5 shrink-0" />
                    <span class="min-w-0 flex-1"><bdi>{{ $building->address }}</bdi></span>
                </flux:text>
            @endif
            @if ($building->notes)
                <flux:text class="pt-1 whitespace-pre-line wrap-anywhere" dir="auto">{{ $building->notes }}</flux:text>
            @endif
        </div>
    </div>

    <section class="space-y-3">
        <div class="flex items-center justify-between gap-3">
            <div>
                <flux:heading size="lg" level="2">{{ __('Apartments') }}</flux:heading>
                @if ($this->apartments->isNotEmpty())
                    <flux:text>{{ __('Total area: :area m²', ['area' => $this->totalArea]) }}</flux:text>
                @endif
            </div>
            <flux:button icon="plus" :href="route('admin.apartments.create', $building)" wire:navigate>
                {{ __('Add apartment') }}
            </flux:button>
        </div>

        @if ($this->apartments->isEmpty())
            <flux:text>{{ __('Nothing here yet.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->apartments as $apt)
                    <li wire:key="apartment-{{ $apt->id }}">
                        <a href="{{ route('admin.apartments.show', $apt) }}" wire:navigate
                           class="flex min-h-14 items-center gap-3 px-4 py-3 active:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:active:bg-zinc-800">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium wrap-anywhere"><bdi>{{ $apt->number }}</bdi></div>
                                <flux:text size="sm" class="wrap-anywhere">
                                    @if ($apt->floor !== null){{ __('Floor :floor', ['floor' => $apt->floor]) }} · @endif{{ __(':area m²', ['area' => \App\Models\Apartment::formatArea($apt->area)]) }}
                                </flux:text>
                                <flux:text size="sm" class="wrap-anywhere">
                                    <bdi>{{ $apt->owner?->name ?? __('No owner') }}</bdi>
                                </flux:text>
                            </div>
                            @php($balance = $apt->balanceCents())
                            <div class="shrink-0 text-end">
                                <flux:text size="sm">{{ $balance < 0 ? __('Credit') : __('Balance') }}</flux:text>
                                <div @class(['font-semibold tabular-nums', 'text-green-700 dark:text-green-400' => $balance < 0])><bdi dir="ltr">{{ Money::format(abs($balance)) }}</bdi></div>
                            </div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-3">
        <div class="flex items-center justify-between gap-3">
            <flux:heading size="lg" level="2">{{ __('Expenses') }}</flux:heading>
            @if ($this->apartments->isNotEmpty())
                <flux:button icon="plus" :href="route('admin.expenses.create', $building)" wire:navigate>
                    {{ __('Add expense') }}
                </flux:button>
            @endif
        </div>

        @if ($this->apartments->isEmpty())
            <flux:text>{{ __('Add apartments to this building first. Expenses are split across its apartments by area.') }}</flux:text>
        @elseif ($this->expenses->isEmpty())
            <flux:text>{{ __('Nothing here yet.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->expenses as $expense)
                    <li wire:key="expense-{{ $expense->id }}">
                        <a href="{{ route('admin.expenses.show', $expense) }}" wire:navigate
                           class="flex min-h-14 items-center gap-3 px-4 py-3 active:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:active:bg-zinc-800">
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
        <flux:heading size="lg" level="2">{{ __('Payments') }}</flux:heading>

        @if ($this->payments->isEmpty())
            <flux:text>{{ __('Nothing here yet.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->payments as $payment)
                    <li wire:key="payment-{{ $payment->id }}">
                        <a href="{{ route('admin.apartments.show', $payment->apartment_id) }}" wire:navigate
                           class="flex min-h-14 items-center gap-3 px-4 py-3 active:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:active:bg-zinc-800">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium wrap-anywhere">{{ __('Apartment') }} <bdi>{{ $payment->apartment->number }}</bdi></div>
                                <flux:text size="sm">{{ $payment->payment_date->translatedFormat('j M Y') }}</flux:text>
                            </div>
                            <div class="shrink-0 font-semibold tabular-nums"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="space-y-3">
        <div class="flex items-center justify-between gap-3">
            <flux:heading size="lg" level="2">{{ __('Announcements') }}</flux:heading>
            <flux:button icon="plus" :href="route('admin.announcements.create', $building)" wire:navigate>
                {{ __('Add announcement') }}
            </flux:button>
        </div>

        @if ($this->announcements->isEmpty())
            <flux:text>{{ __('Nothing here yet.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->announcements as $announcement)
                    <li wire:key="announcement-{{ $announcement->id }}">
                        <a href="{{ route('admin.announcements.edit', $announcement) }}" wire:navigate
                           class="flex min-h-14 items-center gap-3 px-4 py-3 active:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:active:bg-zinc-800">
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
