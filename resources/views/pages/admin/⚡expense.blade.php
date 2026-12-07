<?php

use App\Models\Charge;
use App\Models\Expense;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Expense')] class extends Component {
    public Expense $expense;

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

<section class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :breadcrumbs="[
        [__('Buildings'), route('admin.home')],
        [$expense->building->name, route('admin.buildings.show', $expense->building_id)],
        [$expense->title, null],
    ]">
        <x-slot:title><bdi>{{ $expense->title }}</bdi></x-slot:title>
        <flux:button icon="pencil-square" :href="route('admin.expenses.edit', $expense)" wire:navigate>
            {{ __('Edit') }}
        </flux:button>
    </x-page-header>

    <div class="surface-card overflow-hidden">
        <dl class="grid grid-cols-2">
            <div class="p-5">
                <dt class="text-xs font-medium text-muted-foreground">{{ __('Total') }}</dt>
                <dd class="pt-1 font-heading text-[1.75rem] leading-tight font-semibold text-caramel-ink tabular"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></dd>
            </div>
            <div class="border-s p-5">
                <dt class="text-xs font-medium text-muted-foreground">{{ __('Date') }}</dt>
                <dd class="pt-2 text-base font-medium text-foreground">{{ $expense->expense_date->translatedFormat('j M Y') }}</dd>
            </div>
        </dl>

        @if ($expense->notes)
            <p class="border-t p-5 text-sm whitespace-pre-line text-foreground wrap-anywhere" dir="auto">{{ $expense->notes }}</p>
        @endif
    </div>

    <section class="space-y-4">
        <x-section-heading icon="chart-pie" :title="__('Share per apartment')" />

        <ul class="list-card">
            @foreach ($this->charges as $charge)
                <li wire:key="charge-{{ $charge->id }}" class="flex min-h-14 items-center gap-3 px-4 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="text-[0.9375rem] font-semibold text-foreground wrap-anywhere"><bdi>{{ $charge->apartment->number }}</bdi></div>
                        <flux:text size="sm" class="wrap-anywhere"><bdi>{{ $charge->apartment->owner?->name ?? __('No owner') }}</bdi></flux:text>
                    </div>
                    <div class="shrink-0 font-semibold tabular-nums"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></div>
                </li>
            @endforeach
        </ul>
    </section>
</section>
