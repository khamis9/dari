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

<section class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :breadcrumbs="[
        [__('Buildings'), route('admin.home')],
        [$apartment->building->name, route('admin.buildings.show', $apartment->building)],
        [__('Apartment').' '.$apartment->number, null],
    ]">
        <x-slot:title>{{ __('Apartment') }} <bdi>{{ $apartment->number }}</bdi></x-slot:title>
        <flux:button icon="pencil-square" :href="route('admin.apartments.edit', $apartment)" wire:navigate>
            {{ __('Edit') }}
        </flux:button>
    </x-page-header>

    @if ($this->receiptUrl)
        {{-- Zawaya's success alert. --}}
        <div class="motion-safe:animate-enter rounded-xl border border-success/25 bg-success-soft px-4 py-4" role="status">
            <div class="flex items-center gap-3 text-success">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-card" aria-hidden="true">
                    <flux:icon.check variant="mini" class="size-5" />
                </span>
                <p class="text-[0.9375rem] font-semibold">{{ __('Payment saved.') }}</p>
            </div>
            <flux:button variant="primary" color="green" icon="chat-bubble-left-right" class="mt-4 w-full" :href="$this->receiptUrl" target="_blank" rel="noopener">
                {{ __('Send receipt on WhatsApp') }}
            </flux:button>
        </div>
    @endif

    <div class="surface-card overflow-hidden">
        <dl class="grid gap-x-6 gap-y-4 p-5 sm:grid-cols-2">
            <x-info-item :label="__('Owner')" class="font-medium">
                @if ($apartment->owner)
                    <bdi>{{ $apartment->owner->name }}</bdi> · <bdi dir="ltr">{{ $apartment->owner->phone }}</bdi>
                @else
                    {{ __('No owner') }}
                @endif
            </x-info-item>
            <x-info-item :label="__('Area (m²)')" class="font-medium">
                {{ Apartment::formatArea($apartment->area) }}@if ($apartment->floor !== null) · {{ __('Floor :floor', ['floor' => $apartment->floor]) }}@endif
            </x-info-item>
        </dl>

        <x-balance :cents="$this->balanceCents" size="lg" @class([
            'border-t px-5 py-4',
            'border-danger/15 bg-danger-soft' => $this->balanceCents > 0,
            'border-success/15 bg-success-soft' => $this->balanceCents <= 0,
        ]) />
    </div>

    <div class="grid gap-3 sm:grid-cols-2">
        <flux:button variant="primary" icon="banknotes" class="h-12! text-base!" :href="route('admin.payments.create', $apartment)" wire:navigate>
            {{ __('Record payment') }}
        </flux:button>
        @if ($this->reminderUrl)
            <flux:button icon="chat-bubble-left-right" class="h-12! [&_svg]:text-success" :href="$this->reminderUrl" target="_blank" rel="noopener">
                {{ __('WhatsApp reminder') }}
            </flux:button>
        @endif
    </div>

    <section class="space-y-4">
        <x-section-heading icon="clock" :title="__('History')" />

        @if ($this->history->isEmpty())
            <x-empty-state icon="clock">{{ __('Nothing here yet.') }}</x-empty-state>
        @else
            <ul class="list-card">
                @foreach ($this->history as $row)
                    <li wire:key="{{ $row['key'] }}">
                        <a href="{{ $row['href'] }}" wire:navigate
                           class="pressable-row flex min-h-14 items-center gap-3 px-4 py-3">
                            <x-history-icon :payment="$row['cents'] < 0" />
                            <div class="min-w-0 flex-1">
                                <div class="text-[0.9375rem] font-medium text-foreground wrap-anywhere"><bdi>{{ $row['title'] }}</bdi></div>
                                <flux:text size="sm">{{ $row['date']->translatedFormat('j M Y') }}</flux:text>
                                @if ($row['notes'])
                                    <flux:text size="sm" class="line-clamp-2 wrap-anywhere" dir="auto">{{ $row['notes'] }}</flux:text>
                                @endif
                            </div>
                            <div @class(['shrink-0 font-semibold tabular-nums', 'text-success' => $row['cents'] < 0])>
                                <bdi dir="ltr">{{ $row['cents'] < 0 ? '−'.Money::format(-$row['cents']) : '+'.Money::format($row['cents']) }}</bdi>
                            </div>
                            <flux:icon.chevron-right variant="mini" class="shrink-0 text-muted-foreground/60 rtl:-scale-x-100" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
