<?php

use App\Models\Payment;
use App\Models\Property;
use App\Support\Locales;
use App\Support\Money;
use App\Support\WhatsApp;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Property')] class extends Component {
    public Property $property;

    /** The payment just saved, for the "Send receipt on WhatsApp" button. */
    #[Locked]
    public ?int $receiptPaymentId = null;

    public function mount(Property $property): void
    {
        // The admin's view of a unit or standalone property (client's phone, payments to edit): managing
        // rights, not just viewing. A building has its own page.
        $this->authorize('update', $property);
        abort_if($property->isBuilding(), 404);

        $this->property = $property->load('building', 'owner');

        $id = session('receipt_payment_id');
        if ($id !== null && $property->payments()->whereKey($id)->exists()) {
            $this->receiptPaymentId = (int) $id;
        }
    }

    #[Computed]
    public function balanceCents(): int
    {
        return $this->property->balanceCents();
    }

    #[Computed]
    public function services()
    {
        return $this->property->services()->with('openItem')->inOrder()->get();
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

        return $payment ? WhatsApp::receiptUrl($payment->setRelation('property', $this->property)) : null;
    }

    /** The same receipt as a PDF: a signed link that expires. */
    #[Computed]
    public function receiptPdfUrl(): ?string
    {
        $payment = $this->receiptPayment;

        return $payment ? WhatsApp::receiptPdfUrl($payment->setRelation('property', $this->property)) : null;
    }

    /** Only when the client owes something: no reminder at zero or in credit. */
    #[Computed]
    public function reminderUrl(): ?string
    {
        return $this->balanceCents > 0 ? WhatsApp::reminderUrl($this->property) : null;
    }

    /**
     * Charges and payments together, newest first. Charges add to the balance, payments subtract.
     *
     * @return \Illuminate\Support\Collection<int, array{key: string, date: \Illuminate\Support\Carbon, title: string, notes: ?string, cents: int, href: string, created: mixed}>
     */
    #[Computed]
    public function history()
    {
        $charges = $this->property->charges()->with('expense:id,title,expense_date,contract_id')->get()
            ->map(fn ($c) => [
                'key' => 'charge-'.$c->id,
                'date' => $c->expense->expense_date,
                'title' => $c->expense->displayTitle(),
                'notes' => null,
                'cents' => $c->amount_cents,
                'href' => route('admin.expenses.show', $c->expense_id),
                'created' => $c->created_at,
            ]);

        $payments = $this->property->payments()->with('collectedBy:id,name')->get()
            ->map(fn (Payment $p) => [
                'key' => 'payment-'.$p->id,
                'date' => $p->payment_date,
                'title' => $p->method === 'cash' ? __('Cash payment') : __('Payment'),
                // The collection log: receipt number and the admin who collected it.
                'meta' => __('Receipt :number', ['number' => $p->receiptNumber()]).' · '
                    .($p->collectedBy ? __('Collected by :name', ['name' => $p->collectedBy->name]) : __('Collector not recorded')),
                'notes' => $p->notes,
                'cents' => -$p->amount_cents,
                'href' => route('admin.payments.edit', $p),
                'created' => $p->created_at,
            ]);

        return \App\Support\History::withBalanceAfter(\App\Support\History::newestFirst($charges, $payments));
    }

}; ?>
@php
    $balance = $this->balanceCents;
    $owner = $property->owner;
    $building = $property->building;
    $crumbs = $building
        ? [[__('Properties'), route('admin.home')], [$building->name, route('admin.buildings.show', $building)], [$property->label(), null]]
        : [[__('Properties'), route('admin.home')], [$property->name, null]];
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$building ? route('admin.buildings.show', $building) : route('admin.home')" :label="$building?->name ?? __('Properties')" :crumbs="$crumbs">
        <x-button variant="link" size="sm" :href="route('admin.properties.edit', $property)">{{ __('Edit') }}</x-button>
    </x-top-bar>

    {{--
        Desktop (from 1280px): details and actions in a 380px column, the history beside them; 1024-1279px: the two
        cards side by side above the history. On phones one column (the wrapper is display: contents).
    --}}
    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,340px)_minmax(0,1fr)]">
        <div class="contents lg:grid lg:grid-cols-2 lg:items-start lg:gap-4 xl:flex xl:flex-col xl:items-stretch">
        {{-- Just after recording a payment: a card with the payment's icon (as in History) and the receipt button. --}}
        @if ($this->receiptUrl)
            <section class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline lg:col-span-2" role="status">
                <p class="flex items-center gap-3 text-[15px] font-bold">
                    <x-history-icon payment />
                    <span class="min-w-0">
                        <span class="block">{!! __('Payment saved: :amount.', ['amount' => '<bdi dir="ltr" class="font-latin">'.e(Money::format($this->receiptPayment->amount_cents)).'</bdi>']) !!}</span>
                        <span class="mt-0.5 block text-[13px] font-medium text-muted" data-test="receipt-number">{!! __('Receipt :number', ['number' => '<bdi dir="ltr" class="font-latin">'.e($this->receiptPayment->receiptNumber()).'</bdi>']) !!}</span>
                    </span>
                </p>
                @if ($this->receiptPdfUrl)
                    <x-pdf-action icon="whatsapp" :urls="Locales::each(fn ($l) => WhatsApp::receiptPdfUrl($this->receiptPayment, $l))" :default="$owner->preferredLocale()" target="_blank" rel="noopener" data-test="receipt-pdf-whatsapp">{{ __('Send receipt PDF on WhatsApp') }}</x-pdf-action>
                @endif
                <x-button icon="whatsapp" :href="$this->receiptUrl" target="_blank" rel="noopener">{{ __('Send receipt on WhatsApp') }}</x-button>
                <x-pdf-action icon="download" :urls="Locales::each(fn ($l) => \App\Pdf\Documents::receiptUrl($this->receiptPayment, $l))" download data-test="receipt-download">{{ __('Download receipt PDF') }}</x-pdf-action>
                <x-pdf-action icon="print" :urls="Locales::each(fn ($l) => \App\Pdf\Documents::receiptUrl($this->receiptPayment, $l, print: true))" target="_blank" rel="noopener" data-test="receipt-print">{{ __('Print') }}</x-pdf-action>
            </section>
        @endif

        <section class="flex items-center gap-3.5 lg:rounded-[20px] lg:bg-surface lg:p-5 lg:shadow-hairline">
            @if ($building)
                <x-unit-tile variant="ink" :number="$property->name" />
            @else
                <x-property-photo :property="$property" class="size-14 shrink-0 rounded-2xl" />
            @endif
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3] lg:text-[21px]">
                    @if ($building && $owner)
                        <bdi>{{ $owner->name }}</bdi>
                    @else
                        <bdi>{{ $property->label() }}</bdi>
                    @endif
                </h1>
                <p class="mt-[3px] text-[13.5px] text-muted">
                    @if ($building)
                        {{ $property->label() }} ·
                    @else
                        {{ $property->type->label() }} ·
                    @endif
                    @if ($owner)
                        <a href="{{ route('admin.clients.show', $owner) }}" wire:navigate class="rounded-md font-semibold text-fg-2 hover:underline" data-test="client-link"><bdi>{{ $building ? \App\Models\User::displayPhone($owner->phone) : $owner->name }}</bdi></a>
                    @else
                        {{ __('No client') }}
                    @endif
                </p>
                <x-sale-chip :property="$property" price class="mt-1.5" />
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

            <x-button variant="gold" size="lg" icon="cash" :href="route('admin.payments.create', $property)">{{ __('Record cash payment') }}</x-button>

            {{-- A standalone property is managed directly: its expenses are charged to it in full. --}}
            @if ($property->isStandalone())
                <x-button size="lg" icon="receipt" :href="route('admin.expenses.create', $property)" data-test="add-expense">{{ __('Add expense') }}</x-button>
            @endif

            @if ($this->reminderUrl)
                <x-button icon="whatsapp" class="h-12!" :href="$this->reminderUrl" target="_blank" rel="noopener">{{ __('Send WhatsApp reminder') }}</x-button>
            @endif

            {{-- Desktop: Edit is here (on phones it is in the top bar). --}}
            <x-button variant="link" size="sm" :href="route('admin.properties.edit', $property)" class="-my-1 max-lg:hidden">{{ $building ? __('Edit unit') : __('Edit property') }}</x-button>
        </section>

        <div class="lg:col-span-2 xl:col-span-1"><livewire:account-statement :property="$property" wire:key="statement-{{ $property->id }}" /></div>

        <div class="lg:col-span-2 xl:col-span-1">@include('partials.property-details', ['property' => $property])</div>

        <div class="lg:col-span-2 xl:col-span-1">@include('partials.services-panel', ['services' => $this->services, 'create' => route('admin.services.create', ['property' => $property->id])])</div>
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
                                    <p class="flex text-[14.5px] font-semibold" data-test="history-title"><bdi class="truncate">{{ $row['title'] }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">{{ $row['date']->translatedFormat('j M Y') }}</p>
                                    @if (! empty($row['meta']))
                                        <p class="mt-0.5 text-[12.5px] text-muted" data-test="history-meta"><bdi>{{ $row['meta'] }}</bdi></p>
                                    @endif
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
