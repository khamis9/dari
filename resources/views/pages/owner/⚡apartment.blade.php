<?php

use App\Models\Apartment;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Apartment')] class extends Component {
    public Apartment $apartment;

    public function mount(Apartment $apartment): void
    {
        // Another owner's apartment does not exist for this owner.
        abort_unless((int) $apartment->owner_id === (int) Auth::id(), 404);

        $this->apartment = $apartment->load('building:id,name');
    }

    #[Computed]
    public function balanceCents(): int
    {
        return $this->apartment->balanceCents();
    }

    /**
     * Charges and payments together, newest first. Only charges open a detail page.
     */
    #[Computed]
    public function history()
    {
        $charges = $this->apartment->charges()->with('expense:id,title,expense_date')->get()
            ->map(fn ($c) => [
                'key' => 'charge-'.$c->id,
                'date' => $c->expense->expense_date,
                'title' => $c->expense->title,
                'cents' => $c->amount_cents,
                'href' => route('owner.expenses.show', [$this->apartment, $c->expense_id]),
                'created' => $c->created_at,
            ]);

        $payments = $this->apartment->payments()->get()
            ->map(fn (Payment $p) => [
                'key' => 'payment-'.$p->id,
                'date' => $p->payment_date,
                'title' => __('Payment'),
                'cents' => -$p->amount_cents,
                'href' => null,
                'created' => $p->created_at,
            ]);

        return $charges->concat($payments)
            ->sortBy([['date', 'desc'], ['created', 'desc']])
            ->values();
    }
}; ?>

<section class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :breadcrumbs="[[__('My apartments'), route('owner.home')], [__('Apartment').' '.$apartment->number, null]]">
        <x-slot:title>{{ __('Apartment') }} <bdi>{{ $apartment->number }}</bdi></x-slot:title>
        <x-slot:description><bdi>{{ $apartment->building->name }}</bdi></x-slot:description>
    </x-page-header>

    <x-balance :cents="$this->balanceCents" size="xl" @class([
        'rounded-xl border px-5 py-5 shadow-soft',
        'border-danger/15 bg-danger-soft' => $this->balanceCents > 0,
        'border-success/15 bg-success-soft' => $this->balanceCents <= 0,
    ]) />

    <section class="space-y-4">
        <x-section-heading icon="clock" :title="__('History')" />

        @if ($this->history->isEmpty())
            <x-empty-state icon="clock">{{ __('Nothing here yet.') }}</x-empty-state>
        @else
            <ul class="list-card">
                @foreach ($this->history as $row)
                    <li wire:key="{{ $row['key'] }}">
                        <{{ $row['href'] ? 'a' : 'div' }} @if ($row['href']) href="{{ $row['href'] }}" wire:navigate @endif
                           @class(['flex min-h-16 items-center gap-3 px-4 py-3', 'pressable-row' => $row['href']])>
                            <x-history-icon :payment="$row['cents'] < 0" />
                            <div class="min-w-0 flex-1">
                                <div class="text-[0.9375rem] font-medium text-foreground wrap-anywhere"><bdi>{{ $row['title'] }}</bdi></div>
                                <flux:text size="sm">{{ $row['date']->translatedFormat('j M Y') }}</flux:text>
                            </div>
                            <div @class(['shrink-0 font-semibold tabular-nums', 'text-success' => $row['cents'] < 0])>
                                <bdi dir="ltr">{{ $row['cents'] < 0 ? '−'.Money::format(-$row['cents']) : '+'.Money::format($row['cents']) }}</bdi>
                            </div>
                            @if ($row['href'])
                                <flux:icon.chevron-right variant="mini" class="shrink-0 text-muted-foreground/60 rtl:-scale-x-100" />
                            @else
                                <span class="size-5 shrink-0" aria-hidden="true"></span>
                            @endif
                        </{{ $row['href'] ? 'a' : 'div' }}>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
