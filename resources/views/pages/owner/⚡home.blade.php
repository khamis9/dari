<?php

use App\Models\Announcement;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My apartments')] class extends Component {
    #[Computed]
    public function apartments()
    {
        return Auth::user()->apartments()
            ->with('building:id,name,photo_path')
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->orderBy('building_id')->orderBy('number')
            ->get();
    }

    /** Latest announcements for this owner: their buildings' and their personal ones. */
    #[Computed]
    public function announcements()
    {
        return Announcement::query()
            ->visibleTo(Auth::user())
            ->with('building:id,name')
            ->orderByDesc('announcement_date')->orderByDesc('id')
            ->limit(10)
            ->get();
    }
}; ?>

@php($severalBuildings = $this->apartments->pluck('building_id')->unique()->count() > 1)

<div class="flex flex-col gap-[22px] leading-[normal] lg:gap-6">
    <x-greeting :name="auth()->user()->name" class="lg:hidden" />
    <x-greeting :name="auth()->user()->name" desktop class="max-lg:hidden" />

    {{-- Desktop: the apartment cards side by side. --}}
    <section class="flex flex-col gap-3.5 lg:grid lg:grid-cols-2 lg:gap-4 xl:grid-cols-3" aria-labelledby="my-apartments">
        <h2 id="my-apartments" class="sr-only">{{ __('My apartments') }}</h2>

        @if ($this->apartments->isEmpty())
            <x-empty-state icon="buildings" class="lg:col-span-full">{{ __('No apartments are linked to your account yet.') }}</x-empty-state>
        @else
            @foreach ($this->apartments as $apt)
                @php($balance = $apt->balanceCents())
                {{-- One black card per apartment: the logo as a watermark cut off by the bottom end corner. --}}
                <a href="{{ route('owner.apartments.show', $apt) }}" wire:navigate wire:key="apartment-{{ $apt->id }}"
                   class="pressable relative isolate flex flex-col gap-3.5 overflow-hidden rounded-[22px] bg-ink p-5 text-on-ink ring-1 ring-ink-edge">
                    <img src="/brand/dari/dari-mark-white.svg" alt="" aria-hidden="true" class="pointer-events-none absolute -end-[30px] -bottom-[29px] -z-10 h-auto w-[120px] opacity-[.28] select-none">

                    <div class="flex items-center justify-between gap-2.5">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex h-11 max-w-24 min-w-11 shrink-0 items-center justify-center rounded-[13px] bg-gold/16 px-1 font-latin text-[15px] font-extrabold text-gold">
                                <span class="sr-only">{{ __('Apartment') }}</span>
                                <bdi class="truncate">{{ $apt->number }}</bdi>
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-[15px] font-bold"><bdi>{{ $apt->building->name }}</bdi></p>
                                <p class="mt-px text-[13px] text-on-ink-muted">
                                    @if ($apt->floor !== null){{ __('Floor :floor', ['floor' => $apt->floor]) }} · @endif<bdi dir="ltr">{{ \App\Models\Apartment::displayArea($apt->area) }} m²</bdi>
                                </p>
                            </div>
                        </div>
                        <x-icon name="forward" :size="20" class="text-on-ink-muted" />
                    </div>

                    <div class="flex items-end justify-between gap-2.5 border-t border-gold/30 pt-3.5">
                        <div class="min-w-0">
                            <p class="text-[13px] text-on-ink-muted">{{ $balance > 0 ? __('Amount due') : __('Balance') }}</p>
                            <p class="mt-0.5 font-latin text-[36px] font-extrabold tracking-[-1px]" data-balance="{{ $balance > 0 ? 'owes' : ($balance < 0 ? 'credit' : 'settled') }}">
                                <x-amount :cents="$balance" cents-class="text-[22px] text-on-ink-muted" />
                            </p>
                        </div>
                        <x-status-chip :owes="$balance > 0" size="lg">
                            {{ $balance > 0 ? __('Due') : ($balance < 0 ? __('Credit') : __('Settled')) }}
                        </x-status-chip>
                    </div>
                </a>
            @endforeach
        @endif
    </section>

    <x-push-prompt />

    <section class="flex flex-col gap-3" aria-labelledby="announcements">
        <div class="flex items-center gap-2">
            <x-icon name="megaphone" :size="20" />
            <h2 id="announcements" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Announcements') }}</h2>
        </div>

        @if ($this->announcements->isEmpty())
            <x-empty-state icon="megaphone">{{ __('Nothing here yet.') }}</x-empty-state>
        @else
            <x-data-table sort="date" dir="desc" :search="__('Search announcements')" :label="__('Announcements')" class="max-lg:hidden">
                <x-slot:head>
                    <x-th key="date">{{ __('Date') }}</x-th>
                    <x-th key="title">{{ __('Title') }}</x-th>
                    <x-th>{{ __('Message') }}</x-th>
                    <x-th key="building">{{ __('Building') }}</x-th>
                </x-slot:head>
                @foreach ($this->announcements as $announcement)
                    @php($where = $announcement->isPersonal() ? __('Just for you') : $announcement->building->name)
                    <x-tr wire:key="announcement-row-{{ $announcement->id }}" :href="route('owner.announcements.show', $announcement)"
                          :search="implode(' ', [$announcement->title, $announcement->body, $where, $announcement->announcement_date->translatedFormat('j F Y')])"
                          :sort="['date' => $announcement->announcement_date->toDateString().'-'.str_pad((string) $announcement->id, 10, '0', STR_PAD_LEFT), 'title' => $announcement->title, 'building' => $where]">
                        <td class="whitespace-nowrap text-muted">{{ $announcement->announcement_date->translatedFormat('j M Y') }}</td>
                        <td class="font-semibold">
                            <span class="flex items-center gap-2">
                                <a href="{{ route('owner.announcements.show', $announcement) }}" wire:navigate class="min-w-0 rounded-md hover:underline"><bdi>{{ $announcement->title }}</bdi></a>
                                @if ($announcement->isNew())
                                    <x-new-chip />
                                @endif
                            </span>
                        </td>
                        <td class="max-w-[28rem] truncate text-fg-2" dir="auto">{{ $announcement->body }}</td>
                        <td class="text-fg-2"><bdi>{{ $where }}</bdi></td>
                    </x-tr>
                @endforeach
            </x-data-table>

            @foreach ($this->announcements as $announcement)
                <a href="{{ route('owner.announcements.show', $announcement) }}" wire:navigate wire:key="announcement-{{ $announcement->id }}"
                   class="pressable flex flex-col gap-1.5 rounded-[18px] bg-surface p-4 shadow-hairline lg:hidden">
                    <div class="flex items-center justify-between gap-2.5">
                        <p class="min-w-0 text-[15.5px] font-bold wrap-anywhere"><bdi>{{ $announcement->title }}</bdi></p>
                        @if ($announcement->isNew())
                            <x-new-chip />
                        @endif
                    </div>
                    <p class="line-clamp-3 text-[14px] leading-[1.6] text-fg-2 wrap-anywhere" dir="auto">{{ $announcement->body }}</p>
                    <p class="mt-0.5 text-[12.5px] text-muted">
                        {{ $announcement->announcement_date->translatedFormat('j F Y') }}@if ($announcement->isPersonal()) · {{ __('Just for you') }}@elseif ($severalBuildings) · <bdi>{{ $announcement->building->name }}</bdi>@endif
                    </p>
                </a>
            @endforeach
        @endif
    </section>
</div>
