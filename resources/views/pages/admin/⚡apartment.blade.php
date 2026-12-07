<?php

use App\Models\Apartment;
use App\Models\Payment;
use App\Support\Money;
use App\Support\WhatsApp;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Apartment')] class extends Component {
    public Apartment $apartment;

    /** The payment just saved, for the "Send receipt on WhatsApp" button. */
    #[Locked]
    public ?int $receiptPaymentId = null;

    public function mount(Apartment $apartment): void
    {
        $this->apartment = $apartment->load('building', 'owner');

        $id = session('receipt_payment_id');
        if ($id !== null && $apartment->payments()->whereKey($id)->exists()) {
            $this->receiptPaymentId = (int) $id;
        }
    }

    #[Computed]
    public function balanceCents(): int
    {
        return $this->apartment->balanceCents();
    }

    #[Computed]
    public function receiptUrl(): ?string
    {
        $payment = $this->receiptPaymentId ? Payment::find($this->receiptPaymentId) : null;

        return $payment ? WhatsApp::receiptUrl($payment->setRelation('apartment', $this->apartment)) : null;
    }

    /** Only when the owner owes something: no reminder at zero or in credit. */
    #[Computed]
    public function reminderUrl(): ?string
    {
        return $this->balanceCents > 0 ? WhatsApp::reminderUrl($this->apartment) : null;
    }

    /**
     * Charges and payments together, newest first. Charges add to the balance, payments subtract.
     *
     * @return \Illuminate\Support\Collection<int, array{key: string, date: \Illuminate\Support\Carbon, title: string, notes: ?string, cents: int, href: string, created: mixed}>
     */
    #[Computed]
    public function history()
    {
        $charges = $this->apartment->charges()->with('expense:id,title,expense_date')->get()
            ->map(fn ($c) => [
                'key' => 'charge-'.$c->id,
                'date' => $c->expense->expense_date,
                'title' => $c->expense->title,
                'notes' => null,
                'cents' => $c->amount_cents,
                'href' => route('admin.expenses.show', $c->expense_id),
                'created' => $c->created_at,
            ]);

        $payments = $this->apartment->payments()->get()
            ->map(fn (Payment $p) => [
                'key' => 'payment-'.$p->id,
                'date' => $p->payment_date,
                'title' => __('Payment'),
                'notes' => $p->notes,
                'cents' => -$p->amount_cents,
                'href' => route('admin.payments.edit', $p),
                'created' => $p->created_at,
            ]);

        return $charges->concat($payments)
            ->sortBy([['date', 'desc'], ['created', 'desc']])
            ->values();
    }
}; ?>

<section class="mx-auto w-full max-w-xl space-y-6">
    <div class="flex items-center justify-between gap-3">
        <flux:button variant="subtle" icon="chevron-left" class="-ms-3 min-w-0 rtl:[&_svg]:-scale-x-100 [&>span]:min-w-0" :href="route('admin.buildings.show', $apartment->building)" wire:navigate>
            <span class="block truncate" dir="auto">{{ $apartment->building->name }}</span>
        </flux:button>
        <flux:button icon="pencil-square" :href="route('admin.apartments.edit', $apartment)" wire:navigate>
            {{ __('Edit') }}
        </flux:button>
    </div>

    @if ($this->receiptUrl)
        <flux:callout variant="success" icon="check-circle" :heading="__('Payment saved.')">
            <x-slot name="actions">
                <flux:button variant="primary" color="green" icon="chat-bubble-left-right" :href="$this->receiptUrl" target="_blank" rel="noopener">
                    {{ __('Send receipt on WhatsApp') }}
                </flux:button>
            </x-slot>
        </flux:callout>
    @endif

    <div class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="xl" level="1" class="leading-tight wrap-anywhere">
            {{ __('Apartment') }} <bdi>{{ $apartment->number }}</bdi>
        </flux:heading>

        <dl class="grid grid-cols-2 gap-3">
            <div class="col-span-2">
                <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Owner') }}</dt>
                <dd class="font-medium wrap-anywhere">
                    @if ($apartment->owner)
                        <bdi>{{ $apartment->owner->name }}</bdi> · <bdi dir="ltr">{{ $apartment->owner->phone }}</bdi>
                    @else
                        {{ __('No owner') }}
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ __('Area (m²)') }}</dt>
                <dd class="font-medium">{{ Apartment::formatArea($apartment->area) }}@if ($apartment->floor !== null) · {{ __('Floor :floor', ['floor' => $apartment->floor]) }}@endif</dd>
            </div>
            <div>
                <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ $this->balanceCents < 0 ? __('Credit') : __('Balance') }}</dt>
                <dd @class(['text-lg font-semibold tabular-nums', 'text-green-700 dark:text-green-400' => $this->balanceCents < 0])>
                    <bdi dir="ltr">{{ Money::format(abs($this->balanceCents)) }}</bdi>
                </dd>
            </div>
        </dl>
    </div>

    <div class="grid gap-3">
        <flux:button variant="primary" icon="banknotes" :href="route('admin.payments.create', $apartment)" wire:navigate>
            {{ __('Record payment') }}
        </flux:button>
        @if ($this->reminderUrl)
            <flux:button icon="chat-bubble-left-right" :href="$this->reminderUrl" target="_blank" rel="noopener">
                {{ __('WhatsApp reminder') }}
            </flux:button>
        @endif
    </div>

    <section class="space-y-3">
        <flux:heading size="lg" level="2">{{ __('History') }}</flux:heading>

        @if ($this->history->isEmpty())
            <flux:text>{{ __('Nothing here yet.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->history as $row)
                    <li wire:key="{{ $row['key'] }}">
                        <a href="{{ $row['href'] }}" wire:navigate
                           class="flex min-h-14 items-center gap-3 px-4 py-3 active:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:active:bg-zinc-800">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium wrap-anywhere"><bdi>{{ $row['title'] }}</bdi></div>
                                <flux:text size="sm">{{ $row['date']->translatedFormat('j M Y') }}</flux:text>
                                @if ($row['notes'])
                                    <flux:text size="sm" class="line-clamp-2 wrap-anywhere" dir="auto">{{ $row['notes'] }}</flux:text>
                                @endif
                            </div>
                            <div @class(['shrink-0 font-semibold tabular-nums', 'text-green-700 dark:text-green-400' => $row['cents'] < 0])>
                                <bdi dir="ltr">{{ $row['cents'] < 0 ? '−'.Money::format(-$row['cents']) : '+'.Money::format($row['cents']) }}</bdi>
                            </div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
