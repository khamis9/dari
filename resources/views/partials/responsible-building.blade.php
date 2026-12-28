{{--
    A building's sections for its owners' union responsible (pages::contact.building), read only: units, announcements and
    maintenance; with the accounts open to them, the totals, balances, expenses and payments too.
--}}
@php
    use App\Models\Property;
    use App\Models\User;
    use App\Support\Money;

    $accounts = $this->seesAccounts;
    $tabs = $this->tabs;
    $tab = isset($tabs[$tab]) ? $tab : 'units';
    $state = fn (int $balance): string => $balance > 0 ? __('Due') : ($balance < 0 ? __('Credit') : __('Settled'));
@endphp

@if ($accounts)
    <section class="grid grid-cols-3 gap-2.5 lg:gap-4" aria-label="{{ __('Total') }}" data-test="building-totals">
        <div class="rounded-2xl bg-surface p-3 lg:px-[18px] lg:py-3.5 lg:shadow-hairline">
            <p class="text-[12px] font-medium text-muted lg:text-[13.5px]">{{ __('Units (count)') }}</p>
            <p class="mt-1 font-latin text-[20px] font-extrabold">{{ $this->units->count() }}</p>
        </div>
        <div class="rounded-2xl bg-surface p-3 lg:px-[18px] lg:py-3.5 lg:shadow-hairline">
            <p class="text-[12px] font-medium text-muted lg:text-[13.5px]">{{ __('Total area') }}</p>
            <p class="mt-1 font-latin text-[20px] font-extrabold"><bdi dir="ltr">{{ $this->totalArea }}<span class="text-[13px] font-semibold text-muted"> m²</span></bdi></p>
        </div>
        @php($due = Money::compact($this->dueCents))
        <div @class(['rounded-2xl p-3 lg:px-[18px] lg:py-3.5', 'bg-owes-tint' => $this->dueCents > 0, 'bg-surface lg:shadow-hairline' => $this->dueCents <= 0]) data-test="building-due">
            <p @class(['text-[12px] lg:text-[13.5px]', 'font-semibold text-owes' => $this->dueCents > 0, 'font-medium text-muted' => $this->dueCents <= 0])>{{ __('Due') }}</p>
            <p @class(['mt-1 font-latin font-extrabold whitespace-nowrap', strlen($due) > 7 ? 'text-[16px] leading-[26px] lg:text-[20px]' : 'text-[20px]', 'text-owes' => $this->dueCents > 0])><bdi dir="ltr">{{ $due }}</bdi></p>
        </div>
    </section>
@endif

<div class="flex flex-col gap-4"
     x-data="{
        tab: @js($tab),
        tabs: @js(array_keys($tabs)),
        select(name) {
            this.tab = name;
            const url = new URL(window.location.href);
            name === 'units' ? url.searchParams.delete('tab') : url.searchParams.set('tab', name);
            history.replaceState(history.state, '', url);
        },
        init() {
            const fromUrl = new URLSearchParams(window.location.search).get('tab');
            if (this.tabs.includes(fromUrl)) this.tab = fromUrl;
        },
        move(step) {
            if (document.dir === 'rtl') step = -step;
            this.select(this.tabs[(this.tabs.indexOf(this.tab) + step + this.tabs.length) % this.tabs.length]);
            this.$nextTick(() => this.$root.querySelector(`[role=tab][data-tab=${this.tab}]`)?.focus());
        },
     }">
    <div role="tablist" aria-label="{{ __('Sections') }}" class="flex gap-0.5 rounded-[14px] bg-segment p-1 lg:w-fit lg:gap-1"
         x-on:keydown.arrow-right.prevent="move(1)" x-on:keydown.arrow-left.prevent="move(-1)">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" id="tab-{{ $key }}" data-tab="{{ $key }}" aria-controls="panel-{{ $key }}"
                    aria-selected="{{ $tab === $key ? 'true' : 'false' }}" tabindex="{{ $tab === $key ? '0' : '-1' }}"
                    x-bind:aria-selected="tab === '{{ $key }}'" x-bind:tabindex="tab === '{{ $key }}' ? 0 : -1"
                    x-on:click="select('{{ $key }}')"
                    class="h-10 min-w-0 flex-auto truncate rounded-[11px] px-1 text-[12.5px] font-semibold text-muted transition-colors hover:text-fg aria-selected:bg-ink aria-selected:font-bold aria-selected:text-gold lg:px-4 lg:text-[13.5px]">
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- Units --}}
    <section role="tabpanel" id="panel-units" aria-labelledby="tab-units" x-show="tab === 'units'" @if ($tab !== 'units') style="display: none" @endif>
        @if ($this->units->isEmpty())
            <x-empty-state icon="buildings">{{ __('Nothing here yet.') }}</x-empty-state>
        @else
            <x-data-table sort="floor" :search="__('Search unit or client')" :label="__('Units')" class="max-lg:hidden">
                <x-slot:head>
                    <x-th key="unit">{{ __('Unit') }}</x-th>
                    <x-th key="owner">{{ __('Client') }}</x-th>
                    <x-th key="type">{{ __('Type') }}</x-th>
                    <x-th key="floor">{{ __('Floor') }}</x-th>
                    <x-th key="area">{{ __('Area') }}</x-th>
                    @if ($accounts)
                        <x-th key="balance" end>{{ __('Balance') }}</x-th>
                        <x-th>{{ __('Status') }}</x-th>
                    @endif
                </x-slot:head>
                @foreach ($this->units as $unit)
                    @php($balance = $accounts ? $unit->balanceCents() : null)
                    @php($phone = $accounts && $unit->owner ? User::displayPhone($unit->owner->phone) : null)
                    <x-tr wire:key="unit-row-{{ $unit->id }}"
                          :search="implode(' ', array_filter([$unit->name, $unit->type->label(), $unit->owner?->name, $phone]))"
                          :sort="['unit' => $unit->name, 'owner' => $unit->owner?->name, 'type' => $unit->type->label(), 'floor' => $unit->floor, 'area' => (float) $unit->area, ...($accounts ? ['balance' => $balance] : [])]">
                        <td><x-unit-tile variant="sm" :number="$unit->name" /></td>
                        <td class="font-semibold"><bdi>{{ $unit->owner?->name ?? __('No client') }}</bdi>@if ($phone)<a href="tel:+{{ $unit->owner->whatsappPhone() }}" class="mt-0.5 block w-fit rounded-md text-[12.5px] font-normal text-muted hover:underline"><bdi dir="ltr">{{ $phone }}</bdi></a>@endif</td>
                        <td class="text-fg-2">{{ $unit->type->label() }}</td>
                        <td class="text-fg-2">{{ $unit->floor ?? '—' }}</td>
                        <td class="text-fg-2"><bdi dir="ltr" class="font-latin">{{ Property::displayArea($unit->area) }} m²</bdi></td>
                        @if ($accounts)
                            <td @class(['text-end font-latin font-bold', 'text-owes' => $balance > 0, 'text-ok' => $balance <= 0])><bdi dir="ltr">{{ Money::format(abs($balance)) }}</bdi></td>
                            <td><x-status-chip :owes="$balance > 0">{{ $state($balance) }}</x-status-chip></td>
                        @endif
                    </x-tr>
                @endforeach
            </x-data-table>

            <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                @foreach ($this->units as $unit)
                    @php($balance = $accounts ? $unit->balanceCents() : null)
                    <li wire:key="unit-{{ $unit->id }}" class="flex items-center gap-3 py-3.5" data-test="responsible-unit">
                        <x-unit-tile :number="$unit->name" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[15px] font-bold"><bdi>{{ $unit->owner?->name ?? __('No client') }}</bdi></p>
                            <p class="mt-0.5 text-[12.5px] text-muted">{{ $unit->type->label() }} · @if ($unit->floor !== null){{ __('Floor :floor', ['floor' => $unit->floor]) }} · @endif<bdi dir="ltr">{{ Property::displayArea($unit->area) }} m²</bdi></p>
                            @if ($accounts && $unit->owner)
                                <a href="tel:+{{ $unit->owner->whatsappPhone() }}" class="-my-1 flex min-h-9 w-fit items-center rounded-md text-[13px] font-semibold text-fg-2 underline decoration-border underline-offset-4"><bdi dir="ltr">{{ User::displayPhone($unit->owner->phone) }}</bdi></a>
                            @endif
                        </div>
                        @if ($accounts)
                            <div @class(['shrink-0 text-end', 'text-owes' => $balance > 0, 'text-ok' => $balance <= 0]) data-balance="{{ $balance > 0 ? 'owes' : ($balance < 0 ? 'credit' : 'settled') }}">
                                <p class="font-latin text-[15px] font-extrabold"><bdi dir="ltr">{{ Money::format(abs($balance)) }}</bdi></p>
                                <p class="mt-0.5 flex items-center justify-end gap-1 text-[11.5px] font-semibold">
                                    <x-icon :name="$balance > 0 ? 'clock' : 'check'" :size="11" :stroke="2.4" />
                                    {{ $state($balance) }}
                                </p>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($accounts)
        {{-- Expenses --}}
        <section role="tabpanel" id="panel-expenses" aria-labelledby="tab-expenses" x-show="tab === 'expenses'" @if ($tab !== 'expenses') style="display: none" @endif>
            @if ($this->expenses->isEmpty())
                <x-empty-state icon="receipt">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <x-data-table sort="date" dir="desc" :search="__('Search expenses')" :label="__('Expenses')" class="max-lg:hidden">
                    <x-slot:head>
                        <x-th key="date">{{ __('Date') }}</x-th>
                        <x-th key="title">{{ __('Title') }}</x-th>
                        <x-th key="split">{{ __('Split') }}</x-th>
                        <x-th key="amount" end>{{ __('Amount') }}</x-th>
                    </x-slot:head>
                    @foreach ($this->expenses as $expense)
                        <x-tr wire:key="expense-row-{{ $expense->id }}" :href="route('contact.expenses.show', [$building, $expense])"
                              :search="implode(' ', [$expense->displayTitle(), $expense->expense_date->translatedFormat('j M Y'), $expense->split_mode->label(), Money::format($expense->amount_cents)])"
                              :sort="['date' => $expense->expense_date->toDateString().'-'.str_pad((string) $expense->id, 10, '0', STR_PAD_LEFT), 'title' => $expense->displayTitle(), 'split' => $expense->split_mode->label(), 'amount' => $expense->amount_cents]">
                            <td class="whitespace-nowrap text-muted">{{ $expense->expense_date->translatedFormat('j M Y') }}</td>
                            <td class="font-semibold"><a href="{{ route('contact.expenses.show', [$building, $expense]) }}" wire:navigate class="rounded-md hover:underline"><bdi>{{ $expense->displayTitle() }}</bdi></a></td>
                            <td class="text-fg-2">{{ $expense->split_mode->label() }}</td>
                            <td class="text-end font-latin font-bold"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></td>
                        </x-tr>
                    @endforeach
                </x-data-table>

                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                    @foreach ($this->expenses as $expense)
                        <li wire:key="expense-{{ $expense->id }}">
                            <a href="{{ route('contact.expenses.show', [$building, $expense]) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]" data-test="responsible-expense">
                                <x-history-icon />
                                <div class="min-w-0 flex-1">
                                    <p class="flex text-[14.5px] font-semibold"><bdi class="truncate">{{ $expense->displayTitle() }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">{{ $expense->expense_date->translatedFormat('j M Y') }}</p>
                                </div>
                                <p class="shrink-0 font-latin text-[15px] font-bold"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></p>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Payments: no receipts to open. --}}
        <section role="tabpanel" id="panel-payments" aria-labelledby="tab-payments" x-show="tab === 'payments'" @if ($tab !== 'payments') style="display: none" @endif>
            @if ($this->payments->isEmpty())
                <x-empty-state icon="cash">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <x-data-table sort="date" dir="desc" :search="__('Search payments')" :label="__('Payments')" class="max-lg:hidden">
                    <x-slot:head>
                        <x-th key="date">{{ __('Date') }}</x-th>
                        <x-th key="unit">{{ __('Unit') }}</x-th>
                        <x-th key="owner">{{ __('Client') }}</x-th>
                        <x-th key="amount" end>{{ __('Amount') }}</x-th>
                    </x-slot:head>
                    @foreach ($this->payments as $payment)
                        <x-tr wire:key="payment-row-{{ $payment->id }}"
                              :search="implode(' ', [$payment->property->name, $payment->property->owner?->name, $payment->payment_date->translatedFormat('j M Y'), Money::format($payment->amount_cents)])"
                              :sort="['date' => $payment->payment_date->toDateString().'-'.str_pad((string) $payment->id, 10, '0', STR_PAD_LEFT), 'unit' => $payment->property->name, 'owner' => $payment->property->owner?->name, 'amount' => $payment->amount_cents]">
                            <td class="whitespace-nowrap text-muted">{{ $payment->payment_date->translatedFormat('j M Y') }}</td>
                            <td><x-unit-tile variant="sm" :number="$payment->property->name" /></td>
                            <td class="font-semibold"><bdi>{{ $payment->property->owner?->name ?? __('No client') }}</bdi></td>
                            <td class="text-end font-latin font-bold text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></td>
                        </x-tr>
                    @endforeach
                </x-data-table>

                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                    @foreach ($this->payments as $payment)
                        <li wire:key="payment-{{ $payment->id }}" class="flex items-center gap-3 py-[13px]" data-test="responsible-payment">
                            <x-history-icon payment />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $payment->property->label() }}</bdi></p>
                                <p class="mt-0.5 truncate text-[12.5px] text-muted">{{ $payment->payment_date->translatedFormat('j M Y') }} · <bdi>{{ $payment->property->owner?->name ?? __('No client') }}</bdi></p>
                            </div>
                            <p class="shrink-0 font-latin text-[15px] font-bold text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    {{-- Announcements --}}
    <section role="tabpanel" id="panel-announcements" aria-labelledby="tab-announcements" x-show="tab === 'announcements'" @if ($tab !== 'announcements') style="display: none" @endif>
        @include('partials.contact-announcements', ['announcements' => $this->announcements, 'showBuilding' => false])
    </section>

    {{-- Maintenance --}}
    <section role="tabpanel" id="panel-maintenance" aria-labelledby="tab-maintenance" x-show="tab === 'maintenance'" @if ($tab !== 'maintenance') style="display: none" @endif>
        @if ($this->requests->isEmpty())
            <x-empty-state icon="wrench">{{ __('No requests yet. Tell us what needs fixing.') }}</x-empty-state>
        @else
            <div class="grid gap-3 lg:grid-cols-2 lg:gap-4">
                @foreach ($this->requests as $item)
                    <x-request-card :request="$item" wire:key="request-{{ $item->id }}" />
                @endforeach
            </div>
        @endif
    </section>
</div>
