<?php

use App\Models\Apartment;
use App\Models\Charge;
use App\Models\Expense;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Expense')] class extends Component {
    public Apartment $apartment;
    public Expense $expense;
    public Charge $charge;

    public function mount(Apartment $apartment, Expense $expense): void
    {
        // Only the owner's own apartment, and only an expense that was charged to it.
        abort_unless((int) $apartment->owner_id === (int) Auth::id(), 404);

        $this->charge = $apartment->charges()->where('expense_id', $expense->id)->firstOrFail();
        $this->apartment = $apartment->load('building:id,name');
        $this->expense = $expense;
    }
}; ?>

<section class="mx-auto w-full max-w-xl space-y-6">
    <flux:button variant="subtle" icon="chevron-left" class="-ms-3 rtl:[&_svg]:-scale-x-100" :href="route('owner.apartments.show', $apartment)" wire:navigate>
        {{ __('Apartment') }} <bdi>{{ $apartment->number }}</bdi>
    </flux:button>

    <div class="surface-card overflow-hidden">
        <div class="flex items-start gap-3 p-4">
            <x-history-icon />
            <div class="min-w-0 flex-1 space-y-0.5">
                <flux:heading size="xl" level="1" class="text-2xl! leading-tight font-semibold wrap-anywhere"><bdi>{{ $expense->title }}</bdi></flux:heading>
                <flux:text>{{ $expense->expense_date->translatedFormat('j M Y') }}</flux:text>
            </div>
        </div>

        <dl class="grid grid-cols-2 border-t border-line">
            <div class="bg-brand-50 p-4 dark:bg-brand-950">
                <dt class="text-sm font-medium text-brand-700 dark:text-brand-300">{{ __('Your share') }}</dt>
                <dd class="text-3xl leading-tight font-semibold tracking-tight text-brand-800 tabular-nums dark:text-brand-100"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></dd>
            </div>
            <div class="border-s border-line p-4">
                <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Building total') }}</dt>
                <dd class="pt-1.5 text-xl leading-tight font-semibold tabular-nums"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></dd>
            </div>
        </dl>

        @if ($expense->notes)
            <flux:text class="border-t border-line p-4 whitespace-pre-line wrap-anywhere" dir="auto">{{ $expense->notes }}</flux:text>
        @endif
    </div>
</section>
