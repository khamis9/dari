<?php

use App\Models\PettyCashEntry;
use App\Models\User;
use App\Support\History;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| One admin's petty cash: their balance, then every cash given and spending, the newest first, with the balance
| after each. Spendings awaiting approval or rejected are listed, but do not change it.
*/
new #[Title('Petty cash')] class extends Component {
    #[Locked]
    public User $holder;

    public function mount(User $holder): void
    {
        $this->authorize('viewAny', PettyCashEntry::class);
        // Admins, and whoever held petty cash before their account changed.
        abort_unless($holder->isAdmin() || PettyCashEntry::query()->where('holder_id', $holder->id)->exists(), 404);

        $this->holder = $holder;
    }

    #[Computed]
    public function rows()
    {
        return History::withBalanceAfter(PettyCashEntry::query()->where('holder_id', $this->holder->id)->withCount('attachments')
            ->orderByDesc('entry_date')->orderByDesc('id')->get()->toBase()
            ->map(fn (PettyCashEntry $e): array => [
                'entry' => $e,
                'cents' => $e->balanceCents(),
                'title' => $e->isSpending() ? (string) $e->description : __('Cash given'),
                'url' => $e->isSpending() ? route('admin.petty-cash.show', $e) : route('admin.petty-cash.edit', $e),
            ]));
    }
}; ?>

@php
    $rows = $this->rows;
    $balance = (int) ($rows->first()['after'] ?? 0);
    $pending = (int) $rows->sum(fn (array $row) => $row['entry']->isPending() ? $row['entry']->amount_cents : 0);
    $signed = fn (PettyCashEntry $e): string => ($e->isSpending() ? '−' : '+').Money::format($e->amount_cents);
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.petty-cash.index')" :label="__('Petty cash')"
               :crumbs="[[__('Services'), route('admin.services.index')], [__('Petty cash'), route('admin.petty-cash.index')], [$holder->name, null]]" />

    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,340px)_minmax(0,1fr)]">
        <section class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-raised" data-test="holder-card">
            <div class="flex items-center gap-3">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-gold-tint text-[16px] font-bold text-gold-text" aria-hidden="true">{{ $holder->initial() }}</span>
                <h1 class="min-w-0 text-[20px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $holder->name }}</bdi></h1>
            </div>
            <div>
                <p class="text-[13px] font-medium text-muted">{{ $balance < 0 ? __('Owed to them') : __('In hand') }}</p>
                <p class="mt-1 font-latin text-[38px] font-extrabold tracking-[-1.2px]" data-test="balance"><x-amount :cents="$balance" cents-class="text-[22px]" /></p>
                @if ($pending > 0)
                    <p class="mt-1 text-[13.5px] text-muted" data-test="pending">{!! __(':amount awaiting approval', ['amount' => '<bdi dir="ltr" class="font-latin font-semibold text-fg">'.e(Money::format($pending)).'</bdi>']) !!}</p>
                @endif
            </div>
            <div class="flex flex-col gap-2.5">
                @if ($holder->is(auth()->user()))
                    <x-button variant="gold" icon="receipt" :href="route('admin.petty-cash.create', 'spent')" data-test="record-spending">{{ __('Record spending') }}</x-button>
                @endif
                <x-button icon="wallet" :href="route('admin.petty-cash.create', 'given')" data-test="give-cash">{{ __('Give cash') }}</x-button>
            </div>
        </section>

        <section class="flex min-w-0 flex-col gap-2.5" aria-labelledby="petty-cash-history">
            <h2 id="petty-cash-history" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('History') }}</h2>
            @if ($rows->isEmpty())
                <x-empty-state icon="clock">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <x-data-table :search="__('Search history')" :label="__('History')" class="max-lg:hidden">
                    <x-slot:head>
                        <x-th key="date">{{ __('Date') }}</x-th>
                        <x-th key="title">{{ __('Description') }}</x-th>
                        <x-th key="amount" end>{{ __('Amount') }}</x-th>
                        <x-th end>{{ __('Balance after') }}</x-th>
                    </x-slot:head>
                    @foreach ($rows as $index => $row)
                        @php($entry = $row['entry'])
                        <x-tr wire:key="entry-row-{{ $entry->id }}" :href="$row['url']" data-test="entry-row"
                              :search="implode(' ', [$row['title'], $entry->description, $entry->isSpending() ? $entry->status->label() : '', $entry->entry_date->translatedFormat('j M Y'), Money::format($entry->amount_cents)])"
                              :sort="['date' => count($rows) - $index, 'title' => $row['title'], 'amount' => $entry->isSpending() ? -$entry->amount_cents : $entry->amount_cents]">
                            <td class="whitespace-nowrap text-muted">{{ $entry->entry_date->translatedFormat('j M Y') }}</td>
                            <td>
                                <a href="{{ $row['url'] }}" wire:navigate class="rounded-md font-semibold wrap-anywhere hover:underline"><bdi>{{ $row['title'] }}</bdi></a>
                                @if ($entry->isSpending())<div class="mt-1"><x-petty-cash-chip :status="$entry->status" /></div>@elseif (filled($entry->description))<p class="mt-0.5 line-clamp-1 text-[12.5px] text-muted wrap-anywhere"><bdi>{{ $entry->description }}</bdi></p>@endif
                            </td>
                            <td @class(['text-end font-latin font-bold whitespace-nowrap', 'text-muted' => $row['cents'] === 0])><bdi dir="ltr">{{ $signed($entry) }}</bdi></td>
                            <td class="text-end font-latin whitespace-nowrap text-fg-2"><bdi dir="ltr">{{ ($row['after'] < 0 ? '−' : '').Money::format(abs($row['after'])) }}</bdi></td>
                        </x-tr>
                    @endforeach
                </x-data-table>

                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                    @foreach ($rows as $row)
                        @php($entry = $row['entry'])
                        <li wire:key="entry-{{ $entry->id }}">
                            <a href="{{ $row['url'] }}" wire:navigate class="pressable flex items-start gap-3 py-[13px]" data-test="entry-item">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$entry->isSpending() ? 'receipt' : 'wallet'" :size="18" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="line-clamp-2 text-[14.5px] font-semibold wrap-anywhere"><bdi>{{ $row['title'] }}</bdi></span>
                                    <span class="mt-0.5 block text-[12.5px] text-muted">{{ $entry->entry_date->translatedFormat('j M Y') }}</span>
                                    @if ($entry->isSpending())<x-petty-cash-chip :status="$entry->status" class="mt-1.5" />@endif
                                </span>
                                <span class="shrink-0 text-end">
                                    <bdi dir="ltr" @class(['block font-latin text-[15px] font-bold', 'text-muted' => $row['cents'] === 0])>{{ $signed($entry) }}</bdi>
                                    @if ($row['cents'] !== 0)<span class="mt-0.5 block text-[12px] text-muted">{{ __('Balance') }} <bdi dir="ltr" class="font-latin">{{ ($row['after'] < 0 ? '−' : '').Money::format(abs($row['after'])) }}</bdi></span>@endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
