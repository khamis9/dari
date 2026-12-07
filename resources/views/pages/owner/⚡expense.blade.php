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

<section class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :breadcrumbs="[
        [__('My apartments'), route('owner.home')],
        [__('Apartment').' '.$apartment->number, route('owner.apartments.show', $apartment)],
        [$expense->title, null],
    ]">
        <x-slot:title><bdi>{{ $expense->title }}</bdi></x-slot:title>
        <x-slot:description>{{ $expense->expense_date->translatedFormat('j M Y') }}</x-slot:description>
    </x-page-header>

    <div class="surface-card overflow-hidden">
        <dl class="grid grid-cols-2">
            <div class="p-5">
                <dt class="text-xs font-medium text-muted-foreground">{{ __('Your share') }}</dt>
                <dd class="pt-1 font-heading text-[2rem] leading-tight font-semibold text-caramel-ink tabular"><bdi dir="ltr">{{ Money::format($charge->amount_cents) }}</bdi></dd>
            </div>
            <div class="border-s p-5">
                <dt class="text-xs font-medium text-muted-foreground">{{ __('Building total') }}</dt>
                <dd class="pt-2 text-lg leading-tight font-semibold text-foreground tabular"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></dd>
            </div>
        </dl>

        @if ($expense->notes)
            <p class="border-t p-5 text-sm whitespace-pre-line text-foreground wrap-anywhere" dir="auto">{{ $expense->notes }}</p>
        @endif
    </div>
</section>
