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

    <div class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <div class="space-y-1">
            <flux:heading size="xl" level="1" class="leading-tight wrap-anywhere"><bdi>{{ $expense->title }}</bdi></flux:heading>
            <flux:text>{{ $expense->expense_date->translatedFormat('j M Y') }}</flux:text>
        </div>

        <dl class="grid grid-cols-2 gap-3">
            <div>
                <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Your share') }}</dt>
                <dd class="text-lg font-semibold tabular-nums"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></dd>
            </div>
            <div>
                <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Building total') }}</dt>
                <dd class="text-lg font-semibold tabular-nums"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></dd>
            </div>
        </dl>

        @if ($expense->notes)
            <flux:text class="whitespace-pre-line wrap-anywhere" dir="auto">{{ $expense->notes }}</flux:text>
        @endif
    </div>
</section>
