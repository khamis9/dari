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

<section class="mx-auto w-full max-w-xl space-y-6">
    <flux:button variant="subtle" icon="chevron-left" class="-ms-3 rtl:[&_svg]:-scale-x-100" :href="route('owner.home')" wire:navigate>
        {{ __('My apartments') }}
    </flux:button>

    <div class="surface-card overflow-hidden">
        <div class="space-y-1 p-4">
            <flux:heading size="xl" level="1" class="text-2xl! leading-tight font-semibold wrap-anywhere">
                {{ __('Apartment') }} <bdi>{{ $apartment->number }}</bdi>
            </flux:heading>
            <flux:text class="wrap-anywhere"><bdi>{{ $apartment->building->name }}</bdi></flux:text>
        </div>

        <x-balance :cents="$this->balanceCents" size="xl" @class([
            'border-t border-line px-4 py-5',
            'bg-owes-soft' => $this->balanceCents > 0,
            'bg-paid-soft' => $this->balanceCents <= 0,
        ]) />
    </div>

    <section class="space-y-3">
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
                                <div class="font-medium wrap-anywhere"><bdi>{{ $row['title'] }}</bdi></div>
                                <flux:text size="sm">{{ $row['date']->translatedFormat('j M Y') }}</flux:text>
                            </div>
                            <div @class(['shrink-0 font-semibold tabular-nums', 'text-paid' => $row['cents'] < 0])>
                                <bdi dir="ltr">{{ $row['cents'] < 0 ? '−'.Money::format(-$row['cents']) : '+'.Money::format($row['cents']) }}</bdi>
                            </div>
                            @if ($row['href'])
                                <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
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
