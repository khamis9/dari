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
        // The admin's view of an apartment (owner's phone, payments to edit): managing rights, not just viewing.
        $this->authorize('update', $apartment);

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
    public function receiptPayment(): ?Payment
    {
        return $this->receiptPaymentId ? Payment::find($this->receiptPaymentId) : null;
    }

    #[Computed]
    public function receiptUrl(): ?string
    {
        $payment = $this->receiptPayment;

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
                'title' => $p->method === 'cash' ? __('Cash payment') : __('Payment'),
                'notes' => $p->notes,
                'cents' => -$p->amount_cents,
                'href' => route('admin.payments.edit', $p),
                'created' => $p->created_at,
            ]);

        return \App\Support\History::withBalanceAfter($charges->concat($payments)
            ->sortBy([['date', 'desc'], ['created', 'desc']])
            ->values());
    }

}; ?>
@php
    $balance = $this->balanceCents;
    $owner = $apartment->owner;
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.buildings.show', $apartment->building)" :label="$apartment->building->name"
               :crumbs="[[__('Buildings'), route('admin.home')], [$apartment->building->name, route('admin.buildings.show', $apartment->building)], [__('Apartment').' '.$apartment->number, null]]">
        <x-button variant="link" size="sm" :href="route('admin.apartments.edit', $apartment)">{{ __('Edit') }}</x-button>
    </x-top-bar>

    {{--
        Desktop (from 1280px): details and actions in a 380px column, the history beside them; 1024-1279px: the two
        cards side by side above the history. On phones one column (the wrapper is display: contents).
    --}}
    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <div class="contents lg:grid lg:grid-cols-2 lg:items-start lg:gap-4 xl:flex xl:flex-col">
        {{-- Just after recording a payment: a card with the payment's icon (as in History) and the receipt button. --}}
        @if ($this->receiptUrl)
            <section class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline lg:col-span-2" role="status">
                <p class="flex items-center gap-3 text-[15px] font-bold">
                    <x-history-icon payment />
                    <span>{!! __('Payment saved: :amount.', ['amount' => '<bdi dir="ltr" class="font-latin">'.e(Money::format($this->receiptPayment->amount_cents)).'</bdi>']) !!}</span>
                </p>
                <x-button icon="whatsapp" :href="$this->receiptUrl" target="_blank" rel="noopener">{{ __('Send receipt on WhatsApp') }}</x-button>
            </section>
        @endif

        <section class="flex items-center gap-3.5 lg:rounded-[20px] lg:bg-surface lg:p-5 lg:shadow-hairline">
            <x-unit-tile variant="ink" :number="$apartment->number" />
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3] lg:text-[21px]">
                    @if ($owner)
                        <bdi>{{ $owner->name }}</bdi>
                    @else
                        {{ __('Apartment') }} <bdi>{{ $apartment->number }}</bdi>
                    @endif
                </h1>
                <p class="mt-[3px] text-[13.5px] text-muted">
                    @if ($apartment->floor !== null){{ __('Floor :floor', ['floor' => $apartment->floor]) }} · @endif<bdi dir="ltr">{{ Apartment::displayArea($apartment->area) }} m²</bdi>
                    · @if ($owner)<bdi dir="ltr">{{ \App\Models\User::displayPhone($owner->phone) }}</bdi>@else{{ __('No owner') }}@endif
                </p>
            </div>
        </section>

        {{-- Balance card: the amount and its status; the WhatsApp reminder only when the owner owes. --}}
        <section class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-raised">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[13px] font-medium text-muted">{{ __('Balance') }}</p>
                    <p @class(['mt-1 font-latin text-[38px] font-extrabold tracking-[-1.2px]', 'text-owes' => $balance > 0, 'text-ok' => $balance <= 0])
                       data-balance="{{ $balance > 0 ? 'owes' : ($balance < 0 ? 'credit' : 'settled') }}">
                        <x-amount :cents="$balance" cents-class="text-[22px]" />
                    </p>
                </div>
                <x-status-chip :owes="$balance > 0" size="md" class="mt-1">
                    {{ $balance > 0 ? __('Due') : ($balance < 0 ? __('Credit') : __('Settled')) }}
                </x-status-chip>
            </div>

            <x-button variant="gold" size="lg" icon="cash" :href="route('admin.payments.create', $apartment)">{{ __('Record cash payment') }}</x-button>

            @if ($this->reminderUrl)
                <x-button icon="whatsapp" class="h-12!" :href="$this->reminderUrl" target="_blank" rel="noopener">{{ __('Send WhatsApp reminder') }}</x-button>
            @endif

            {{-- Desktop: Edit is here (on phones it is in the top bar). --}}
            <x-button variant="link" size="sm" :href="route('admin.apartments.edit', $apartment)" class="-my-1 max-lg:hidden">{{ __('Edit apartment') }}</x-button>
        </section>
        </div>

        <x-history-table :rows="$this->history" class="max-lg:hidden" />

        <section class="flex flex-col gap-2.5 lg:hidden">
            <h2 class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('History') }}</h2>

            @if ($this->history->isEmpty())
                <x-empty-state icon="clock">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                    @foreach ($this->history as $row)
                        <li wire:key="{{ $row['key'] }}">
                            <a href="{{ $row['href'] }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]">
                                <x-history-icon :payment="$row['cents'] < 0" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $row['title'] }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">{{ $row['date']->translatedFormat('j M Y') }}</p>
                                    @if ($row['notes'])
                                        <p class="mt-0.5 line-clamp-2 text-[12.5px] text-muted wrap-anywhere" dir="auto">{{ $row['notes'] }}</p>
                                    @endif
                                </div>
                                <p @class(['shrink-0 font-latin text-[15px] font-bold', 'text-ok' => $row['cents'] < 0])>
                                    <bdi dir="ltr">{{ $row['cents'] < 0 ? '−'.Money::format(-$row['cents']) : '+'.Money::format($row['cents']) }}</bdi>
                                </p>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
