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

<section class="mx-auto w-full max-w-xl space-y-6">
    <div class="flex items-center justify-between gap-3">
        <flux:button variant="subtle" icon="chevron-left" class="-ms-3 min-w-0 rtl:[&_svg]:-scale-x-100 [&>span]:min-w-0" :href="route('admin.buildings.show', $expense->building_id)" wire:navigate>
            <span class="block truncate" dir="auto">{{ $expense->building->name }}</span>
        </flux:button>
        <flux:button icon="pencil-square" :href="route('admin.expenses.edit', $expense)" wire:navigate>
            {{ __('Edit') }}
        </flux:button>
    </div>

    <div class="surface-card overflow-hidden">
        <div class="flex items-start gap-3 p-4">
            <x-history-icon />
            <flux:heading size="xl" level="1" class="min-w-0 flex-1 text-2xl! leading-tight font-semibold wrap-anywhere"><bdi>{{ $expense->title }}</bdi></flux:heading>
        </div>

        <dl class="grid grid-cols-2 border-t border-line">
            <div class="bg-brand-50 p-4 dark:bg-brand-950">
                <dt class="text-sm font-medium text-brand-700 dark:text-brand-300">{{ __('Total') }}</dt>
                <dd class="text-2xl leading-tight font-semibold tracking-tight text-brand-800 tabular-nums dark:text-brand-100"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></dd>
            </div>
            <div class="border-s border-line p-4">
                <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Date') }}</dt>
                <dd class="pt-1 text-lg font-semibold">{{ $expense->expense_date->translatedFormat('j M Y') }}</dd>
            </div>
        </dl>

        @if ($expense->notes)
            <flux:text class="border-t border-line p-4 whitespace-pre-line wrap-anywhere" dir="auto">{{ $expense->notes }}</flux:text>
        @endif
    </div>

    <section class="space-y-3">
        <x-section-heading icon="chart-pie" :title="__('Share per apartment')" />

        <ul class="list-card">
            @foreach ($this->charges as $charge)
                <li wire:key="charge-{{ $charge->id }}" class="flex min-h-14 items-center gap-3 px-4 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold wrap-anywhere"><bdi>{{ $charge->apartment->number }}</bdi></div>
                        <flux:text size="sm" class="wrap-anywhere"><bdi>{{ $charge->apartment->owner?->name ?? __('No owner') }}</bdi></flux:text>
                    </div>
                    <div class="shrink-0 font-semibold tabular-nums"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></div>
                </li>
            @endforeach
        </ul>
    </section>
</section>
