<?php

use App\Models\PettyCashEntry;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Petty cash: what each admin holds (cash given minus approved spendings), and the spendings waiting for approval.
*/
new #[Title('Petty cash')] class extends Component {
    public function mount(): void
    {
        $this->authorize('viewAny', PettyCashEntry::class);
    }

    #[Computed]
    public function holders()
    {
        return PettyCashEntry::holders();
    }

    /** Waiting the longest first. */
    #[Computed]
    public function pending()
    {
        return PettyCashEntry::query()->pending()->with('holder:id,name')->withCount('attachments')->orderBy('entry_date')->orderBy('id')->get();
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.services.index')" :label="__('Services')"
               :crumbs="[[__('Services'), route('admin.services.index')], [__('Petty cash'), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="__('Petty cash')">
            <div class="flex flex-wrap gap-2.5">
                <x-button size="sm" icon="wallet" :href="route('admin.petty-cash.create', 'given')" data-test="give-cash">{{ __('Give cash') }}</x-button>
                <x-button size="sm" variant="gold" icon="receipt" :href="route('admin.petty-cash.create', 'spent')" class="font-bold" data-test="record-spending">{{ __('Record spending') }}</x-button>
            </div>
        </x-page-header>

        <x-tracking-tabs current="petty_cash" />

        <div class="flex flex-col gap-5 lg:grid lg:grid-cols-1 lg:items-start xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
            <section class="flex flex-col gap-2.5" aria-labelledby="petty-cash-holders">
                <h2 id="petty-cash-holders" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Balances') }}</h2>
                @if ($this->holders->isEmpty())
                    <x-empty-state icon="wallet">{{ __('No petty cash yet. Start by recording cash given to an admin.') }}</x-empty-state>
                @else
                    <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                        @foreach ($this->holders as $row)
                            <li wire:key="holder-{{ $row['holder']->id }}">
                                <a href="{{ route('admin.petty-cash.holder', $row['holder']) }}" wire:navigate class="pressable flex items-center gap-3 py-3.5" data-test="holder">
                                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-gold-tint text-[16px] font-bold text-gold-text" aria-hidden="true">{{ $row['holder']->initial() }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-[15px] font-bold"><bdi>{{ $row['holder']->name }}</bdi></span>
                                        <span class="mt-0.5 block text-[12.5px] text-muted">
                                            @if ($row['pending'] > 0)
                                                {!! __(':amount awaiting approval', ['amount' => '<bdi dir="ltr" class="font-latin">'.e(Money::format($row['pending'])).'</bdi>']) !!}
                                            @else
                                                {{ __('Nothing to approve') }}
                                            @endif
                                        </span>
                                    </span>
                                    <span class="shrink-0 text-end" data-test="holder-balance">
                                        <bdi dir="ltr" class="block font-latin text-[16px] font-extrabold">{{ Money::format(abs($row['balance'])) }}</bdi>
                                        <span class="mt-0.5 block text-[12px] text-muted">{{ $row['balance'] < 0 ? __('Owed to them') : __('In hand') }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="flex min-w-0 flex-col gap-2.5" aria-labelledby="petty-cash-pending">
                <h2 id="petty-cash-pending" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Awaiting approval') }}</h2>
                @if ($this->pending->isEmpty())
                    <x-empty-state icon="check">{{ __('No spending awaits approval.') }}</x-empty-state>
                @else
                    <x-data-table query="''" :label="__('Awaiting approval')" class="max-lg:hidden">
                        <x-slot:head>
                            <x-th key="date">{{ __('Date') }}</x-th>
                            <x-th key="what">{{ __('What for') }}</x-th>
                            <x-th key="holder">{{ __('Spent by') }}</x-th>
                            <x-th key="amount" end>{{ __('Amount') }}</x-th>
                            <x-th><span class="sr-only">{{ __('Open') }}</span></x-th>
                        </x-slot:head>
                        @foreach ($this->pending as $entry)
                            <x-tr wire:key="pending-row-{{ $entry->id }}" :href="route('admin.petty-cash.show', $entry)" data-test="pending-row"
                                  :sort="['date' => $entry->entry_date->toDateString(), 'what' => $entry->description, 'holder' => $entry->holder->name, 'amount' => $entry->amount_cents]">
                                <td class="whitespace-nowrap text-muted">{{ $entry->entry_date->translatedFormat('j M Y') }}</td>
                                <td class="font-semibold wrap-anywhere"><a href="{{ route('admin.petty-cash.show', $entry) }}" wire:navigate class="rounded-md hover:underline"><bdi>{{ $entry->description }}</bdi></a></td>
                                <td class="text-fg-2"><bdi>{{ $entry->holder->name }}</bdi></td>
                                <td class="text-end font-latin font-bold whitespace-nowrap"><bdi dir="ltr">{{ Money::format($entry->amount_cents) }}</bdi></td>
                                <td class="text-end"><a href="{{ route('admin.petty-cash.show', $entry) }}" wire:navigate class="rounded-md text-[13.5px] font-semibold whitespace-nowrap hover:underline">{{ __('Review') }}</a></td>
                            </x-tr>
                        @endforeach
                    </x-data-table>

                    <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                        @foreach ($this->pending as $entry)
                            <li wire:key="pending-{{ $entry->id }}">
                                <a href="{{ route('admin.petty-cash.show', $entry) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]" data-test="pending-item">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gold-tint text-gold-text" aria-hidden="true"><x-icon name="receipt" :size="18" /></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="line-clamp-2 text-[14.5px] font-semibold wrap-anywhere"><bdi>{{ $entry->description }}</bdi></span>
                                        <span class="mt-0.5 block truncate text-[12.5px] text-muted"><bdi>{{ $entry->holder->name }}</bdi> · {{ $entry->entry_date->translatedFormat('j M Y') }}</span>
                                    </span>
                                    <bdi dir="ltr" class="shrink-0 font-latin text-[15px] font-bold">{{ Money::format($entry->amount_cents) }}</bdi>
                                    <x-icon name="forward" :size="17" class="text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</div>
