<?php

use App\Models\Payment;
use App\Models\RentPayment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| The collection log: every receipt voucher, newest first, with who received the money from whom. Rent
| receipts are in it too (one voucher book): marked "Rent", each opens its rent payment.
| Who collected each payment is shown here and on the payment, never on the PDF.
*/
new #[Title('Receipts')] class extends Component {
    public const PAGE = 50;

    /** Receipt number (2026/3), client, property or the admin who collected it. Kept in the address (?q=). */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    public int $limit = self::PAGE;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updatedSearch(): void
    {
        $this->limit = self::PAGE;
    }

    public function more(): void
    {
        $this->limit += self::PAGE;
    }

    /**
     * Payments or rent payments matching the search: a receipt number ("2026/3"), or who paid, who
     * collected it, the property or its building.
     *
     * @template T of Payment|RentPayment
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    private function search(Builder $query, bool $rent): Builder
    {
        $search = trim(User::toLatinDigits($this->search));

        return $query->when($search !== '', function (Builder $query) use ($search, $rent): void {
            if (preg_match('#^(\d{4})\s*/\s*(\d+)$#', $search, $m) === 1) {
                $query->where('receipt_year', (int) $m[1])->where('receipt_number', (int) $m[2]);

                return;
            }

            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $place = fn (Builder $p) => $p->where('name', 'like', $like)
                ->orWhereHas('building', fn (Builder $b) => $b->where('name', 'like', $like));

            $query->where(fn (Builder $q) => $q
                ->where('received_from', 'like', $like)
                ->orWhereHas('collectedBy', fn (Builder $u) => $u->where('name', 'like', $like))
                ->when($rent,
                    fn (Builder $q) => $q->orWhereHas('lease.property', $place),
                    fn (Builder $q) => $q->orWhereHas('property', $place)));
        });
    }

    /** Both kinds of receipts, by number, newest first: the next page's worth of each, merged. */
    #[Computed]
    public function receipts()
    {
        $this->authorize('viewAny', User::class);

        $order = fn (Builder $q) => $q->orderByDesc('receipt_year')->orderByDesc('receipt_number')->orderByDesc('id')->limit($this->limit + 1);

        $payments = $this->search(Payment::query(), false)
            ->with('property:id,name,type,building_id', 'property.building:id,name', 'collectedBy:id,name')
            ->tap($order)->get();

        $rent = $this->search(RentPayment::query(), true)
            ->with('lease:id,property_id', 'lease.property:id,name,type,building_id', 'lease.property.building:id,name', 'collectedBy:id,name')
            ->tap($order)->get();

        return $payments->toBase()->concat($rent)
            ->sortBy([['receipt_year', 'desc'], ['receipt_number', 'desc']])
            ->values()
            ->take($this->limit + 1);
    }

    #[Computed]
    public function total(): int
    {
        return Payment::count() + RentPayment::count();
    }
}; ?>

@php
    $rows = $this->receipts->take($limit);
    $hasMore = $this->receipts->count() > $limit;
    $searching = trim($search) !== '';
    $collector = fn (Payment|RentPayment $p): string => $p->collectedBy ? $p->collectedBy->name : __('Not recorded');
    $place = fn (Payment|RentPayment $p): string => $p instanceof RentPayment ? $p->lease->property->fullLabel() : $p->property->fullLabel();
    $edit = fn (Payment|RentPayment $p): string => $p instanceof RentPayment ? route('admin.rent-payments.edit', $p) : route('admin.payments.edit', $p);
    $key = fn (Payment|RentPayment $p): string => ($p instanceof RentPayment ? 'rent-' : '').$p->id;
@endphp

<div class="flex flex-col gap-5 leading-[normal]">
    <x-top-bar :back="route('admin.home')" :label="__('Properties')" :crumbs="[[__('Properties'), route('admin.home')], [__('Receipts'), null]]" />

    <x-page-header :title="__('Receipts')" :description="__('Every cash payment with its receipt number, and who collected it. Rent receipts too.')" />

    @if ($this->total > 0)
        <div role="search" class="lg:max-w-[480px]">
            <x-search-input size="lg" wire:model.live.debounce.250ms="search" data-test="receipt-search"
                            :placeholder="__('Search by number, client or collector')" :hint="__('Number, client, property or collector')" />
        </div>
    @endif

    @if ($rows->isEmpty())
        @if ($searching)
            <x-empty-state icon="search" data-test="no-results">{{ __('No receipts match “:search”.', ['search' => trim($search)]) }}</x-empty-state>
        @else
            <x-empty-state icon="receipt">{{ __('No payments yet.') }}</x-empty-state>
        @endif
    @else
        {{-- Desktop: a table; each row opens the payment. --}}
        <x-data-table query="''" :label="__('Receipts')" class="max-lg:hidden">
            <x-slot:head>
                <x-th>{{ __('Receipt') }}</x-th>
                <x-th>{{ __('Date') }}</x-th>
                <x-th>{{ __('Received from') }}</x-th>
                <x-th>{{ __('Property') }}</x-th>
                <x-th>{{ __('Collected by') }}</x-th>
                <x-th end>{{ __('Amount') }}</x-th>
            </x-slot:head>
            @foreach ($rows as $payment)
                <x-tr wire:key="receipt-row-{{ $key($payment) }}" :href="$edit($payment)" data-test="receipt-row">
                    <td class="whitespace-nowrap">
                        <a href="{{ $edit($payment) }}" wire:navigate class="rounded-md font-latin font-semibold hover:underline"><bdi dir="ltr">{{ $payment->receiptNumber() }}</bdi></a>
                        @if ($payment instanceof RentPayment)
                            <span class="mt-1 block w-fit rounded-full bg-gold-tint px-2 py-0.5 text-[11.5px] font-semibold text-gold-text" data-test="rent-receipt">{{ __('Rent') }}</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-muted">{{ $payment->payment_date->translatedFormat('j M Y') }}</td>
                    <td class="font-semibold"><bdi>{{ $payment->received_from ?? '—' }}</bdi></td>
                    <td class="text-fg-2"><bdi>{{ $place($payment) }}</bdi></td>
                    <td @class(['text-muted' => ! $payment->collectedBy])><bdi>{{ $collector($payment) }}</bdi></td>
                    <td class="text-end font-latin font-bold whitespace-nowrap text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></td>
                </x-tr>
            @endforeach
        </x-data-table>

        {{-- Phones: list cards. --}}
        <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
            @foreach ($rows as $payment)
                <li wire:key="receipt-{{ $key($payment) }}">
                    <a href="{{ $edit($payment) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]" data-test="receipt-item">
                        <x-history-icon payment />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $payment->received_from ?? '—' }}</bdi></p>
                            <p class="mt-0.5 truncate text-[12.5px] text-muted">
                                {!! __('Receipt :number', ['number' => '<bdi dir="ltr" class="font-latin">'.e($payment->receiptNumber()).'</bdi>']) !!}@if ($payment instanceof RentPayment) · {{ __('Rent') }}@endif · {{ $payment->payment_date->translatedFormat('j M Y') }}
                            </p>
                            <p class="mt-0.5 truncate text-[12.5px] text-muted">
                                <bdi>{{ $place($payment) }}</bdi> ·
                                @if ($payment->collectedBy)
                                    {!! __('Collected by :name', ['name' => '<bdi>'.e($payment->collectedBy->name).'</bdi>']) !!}
                                @else
                                    {{ __('Collector not recorded') }}
                                @endif
                            </p>
                        </div>
                        <p class="shrink-0 font-latin text-[15px] font-bold text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></p>
                    </a>
                </li>
            @endforeach
        </ul>

        @if ($hasMore)
            <x-button wire:click="more" class="self-center" data-test="more-receipts">{{ __('Show more') }}</x-button>
        @endif
    @endif
</div>
