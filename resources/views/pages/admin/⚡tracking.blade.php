<?php

use App\Enums\TrackingArea;
use App\Models\Service;
use App\Support\Money;
use App\Support\Tracking;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| The company's tracking lists, one at a time (?area=): municipality fees and cleaning invoices, each either still
| open or already paid; and the dates of contract and lease renewals with the pest control visits. Petty cash, the
| fourth, has its own page.
*/
new #[Title('Tracking')] class extends Component {
    #[Url(except: '')]
    public string $area = '';

    /** Municipality fees and cleaning invoices: open or done. */
    #[Url(except: 'open')]
    public string $filter = 'open';

    public function mount(): void
    {
        $this->authorize('viewAny', Service::class);

        $this->area = (TrackingArea::tryFrom($this->area) ?? TrackingArea::Municipality)->value;
        $this->show($this->filter);
    }

    public function show(string $filter): void
    {
        $this->filter = $filter === 'done' ? 'done' : 'open';
    }

    /** Never from the browser as it is: an unknown area is the first one. */
    private function current(): TrackingArea
    {
        return TrackingArea::tryFrom($this->area) ?? TrackingArea::Municipality;
    }

    #[Computed]
    public function items()
    {
        $this->authorize('viewAny', Service::class);

        return Tracking::items($this->current(), done: $this->filter === 'done');
    }

    #[Computed]
    public function dates()
    {
        $this->authorize('viewAny', Service::class);

        return Tracking::dates();
    }
}; ?>

@php
    $current = TrackingArea::tryFrom($area) ?? TrackingArea::Municipality;
    $isDates = $current === TrackingArea::Dates;
    $payment = $current->subtype()->type()->isPayment();
    $done = $filter === 'done';
    $create = route('admin.services.create', ['subtype' => $current->subtype()->value]);
    $add = match ($current) {
        TrackingArea::Municipality => __('Add fees'),
        TrackingArea::Cleaning => __('Add cleaning'),
        TrackingArea::Dates => __('Add pest control'),
    };
    $kindIcons = ['contract' => 'note', 'lease' => 'key', 'pest_control' => 'sparkle'];
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.services.index')" :label="__('Services')"
               :crumbs="[[__('Services'), route('admin.services.index')], [$current->label(), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$current->label()">
            <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="$create" data-test="add-tracked">{{ $add }}</x-button>
        </x-page-header>

        <x-tracking-tabs :current="$current->value" />

        @if ($isDates)
            @if ($this->dates->isEmpty())
                <x-empty-state icon="calendar">{{ __('No contract, lease or pest control dates yet.') }}</x-empty-state>
            @else
                <x-data-table sort="date" :search="__('Search')" :label="$current->label()" class="max-lg:hidden">
                    <x-slot:head>
                        <x-th key="date">{{ __('Date') }}</x-th>
                        <x-th key="kind">{{ __('What') }}</x-th>
                        <x-th key="for">{{ __('For (service)') }}</x-th>
                        <x-th key="documents">{{ __('Documents') }}</x-th>
                    </x-slot:head>
                    @foreach ($this->dates as $row)
                        <x-tr wire:key="date-row-{{ $row['key'] }}" :href="$row['url']" data-test="date-row"
                              :search="implode(' ', [$row['kind_label'], $row['title'], $row['place'], $row['date']?->translatedFormat('j M Y')])"
                              :sort="['date' => $row['date']?->toDateString() ?? '9999', 'kind' => $row['kind_label'], 'for' => $row['title'], 'documents' => $row['documents']]">
                            <td><x-due-date :date="$row['date']" :overdue="$row['overdue']" :due="$row['due']" /></td>
                            <td class="whitespace-nowrap text-fg-2"><span class="flex items-center gap-2"><x-icon :name="$kindIcons[$row['kind']]" :size="16" class="text-gold-text" />{{ $row['kind_label'] }}</span></td>
                            <td>
                                <a href="{{ $row['url'] }}" wire:navigate class="rounded-md font-semibold wrap-anywhere hover:underline">@if ($row['kind'] === 'pest_control' && $row['property'])<x-place :property="$row['property']" common />@else<bdi>{{ $row['title'] }}</bdi>@endif</a>
                                @if ($row['kind'] === 'lease')<x-place :property="$row['property']" class="mt-0.5 block text-[12.5px] text-muted" />@elseif ($row['place'] !== '')<span class="mt-0.5 block text-[12.5px] text-muted">{{ $row['place'] }}</span>@endif
                            </td>
                            <td class="whitespace-nowrap text-fg-2">@if ($row['documents'])<span class="inline-flex items-center gap-1.5"><x-icon name="note" :size="15" class="text-muted" />{{ $row['documents'] }}</span>@else<span class="text-muted">—</span>@endif</td>
                        </x-tr>
                    @endforeach
                </x-data-table>

                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                    @foreach ($this->dates as $row)
                        <li wire:key="date-{{ $row['key'] }}">
                            <a href="{{ $row['url'] }}" wire:navigate class="pressable flex items-center gap-3 py-3.5" data-test="date-item">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$kindIcons[$row['kind']]" :size="18" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="line-clamp-2 text-[14.5px] font-semibold wrap-anywhere">@if ($row['kind'] === 'pest_control' && $row['property'])<x-place :property="$row['property']" common />@else<bdi>{{ $row['title'] }}</bdi>@endif</span>
                                    <span class="mt-0.5 line-clamp-2 text-[12.5px] text-muted wrap-anywhere">{{ $row['kind_label'] }}@if ($row['kind'] === 'lease') · <x-place :property="$row['property']" />@elseif ($row['place'] !== '') · {{ $row['place'] }}@endif</span>
                                    <span class="mt-1 flex flex-wrap items-center gap-x-3 text-[13px]">
                                        <x-due-date :date="$row['date']" :overdue="$row['overdue']" :due="$row['due']" />
                                        @if ($row['documents'])<span class="inline-flex items-center gap-1 text-[12.5px] text-muted"><x-icon name="note" :size="13" />{{ trans_choice(':count document|:count documents', $row['documents']) }}</span>@endif
                                    </span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @else
            <div role="group" aria-label="{{ __('Show') }}" class="flex gap-1.5">
                @foreach (['open' => $payment ? __('To pay') : __('To come'), 'done' => $payment ? __('Paid (history)') : __('Done (history)')] as $key => $label)
                    <button type="button" wire:click="show('{{ $key }}')" data-test="filter-{{ $key }}" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                            class="h-11 rounded-full bg-segment px-4.5 text-[13.5px] font-semibold text-muted transition-colors hover:text-fg aria-pressed:bg-ink aria-pressed:font-bold aria-pressed:text-gold lg:h-9">
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            @if ($this->items->isEmpty())
                <x-empty-state :icon="$current->icon()">{{ $done ? __('Nothing recorded yet.') : __('Nothing in this list.') }}</x-empty-state>
            @else
                <x-data-table :search="__('Search')" :label="$current->label()" class="max-lg:hidden" wire:key="items-{{ $area }}-{{ $filter }}">
                    <x-slot:head>
                        <x-th key="for">{{ __('For (service)') }}</x-th>
                        <x-th key="due">{{ __('Due on') }}</x-th>
                        @if ($done)<x-th key="done">{{ $payment ? __('Paid on') : __('Done on') }}</x-th>@endif
                        <x-th>{{ __('Documents') }}</x-th>
                        @if ($done)<x-th>{{ __('Charged') }}</x-th>@else<x-th key="frequency">{{ __('How often') }}</x-th>@endif
                        <x-th key="amount" end>{{ __('Amount') }}</x-th>
                    </x-slot:head>
                    @foreach ($this->items as $item)
                        @php($cents = $item->expectedCents())
                        @php($url = $done ? route('admin.service-items.edit', $item) : route('admin.services.show', $item->service_id))
                        <x-tr wire:key="item-row-{{ $item->id }}" :href="$url" data-test="item-row"
                              :search="implode(' ', [$item->service->displayTitle(), $item->service->placeLabel(), $item->service->property?->owner?->name, ($item->done_on ?? $item->due_on)?->translatedFormat('j M Y')])"
                              :sort="['for' => $item->service->placeLabel(), 'due' => $item->due_on?->toDateString() ?? '9999', 'done' => $item->done_on?->toDateString(), 'frequency' => $item->service->frequency->label(), 'amount' => $cents]">
                            <td>
                                <a href="{{ $url }}" wire:navigate class="rounded-md font-semibold wrap-anywhere hover:underline"><x-service-place :service="$item->service" /></a>
                                <bdi class="mt-0.5 block w-fit text-[12.5px] text-muted">{{ implode(' · ', array_filter([$item->service->title, $item->service->property?->owner?->name])) }}</bdi>
                            </td>
                            <td><x-due-date :date="$item->due_on" :overdue="$item->isOverdue()" :due="$item->isDue()" /></td>
                            @if ($done)<td class="whitespace-nowrap">{{ $item->done_on->translatedFormat('j M Y') }}</td>@endif
                            <td class="whitespace-nowrap">
                                @forelse ($item->attachments->take(2) as $attachment)
                                    <a href="{{ $attachment->url() }}" target="_blank" rel="noopener" title="{{ $attachment->name }}" class="flex w-fit max-w-[11rem] items-center gap-1.5 rounded-md text-[13px] font-semibold hover:underline">
                                        <x-icon :name="$attachment->isPdf() ? 'note' : 'photo'" :size="15" class="text-muted" /><bdi class="truncate">{{ $attachment->name }}</bdi>
                                    </a>
                                @empty
                                    <span class="text-muted">—</span>
                                @endforelse
                                @if ($item->attachments->count() > 2)<span class="text-[12.5px] text-muted">+{{ $item->attachments->count() - 2 }}</span>@endif
                            </td>
                            @if ($done)<td class="whitespace-nowrap">@include('partials.charged-mark', ['item' => $item])</td>@else<td class="whitespace-nowrap text-fg-2">{{ $item->service->frequency->label() }}</td>@endif
                            <td class="text-end font-latin font-bold whitespace-nowrap">@if ($cents !== null)<bdi dir="ltr">{{ Money::format($cents) }}</bdi>@else<span class="font-normal text-muted">—</span>@endif</td>
                        </x-tr>
                    @endforeach
                </x-data-table>

                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                    @foreach ($this->items as $item)
                        @php($cents = $item->expectedCents())
                        <li wire:key="item-{{ $item->id }}">
                            <a href="{{ $done ? route('admin.service-items.edit', $item) : route('admin.services.show', $item->service_id) }}" wire:navigate class="pressable flex items-start justify-between gap-3 py-3.5" data-test="item-card">
                                <span class="min-w-0 flex-1">
                                    <x-service-place :service="$item->service" class="line-clamp-2 text-[14.5px] font-semibold wrap-anywhere" />
                                    @if (filled($item->service->title))<span class="mt-0.5 block truncate text-[12.5px] text-muted"><bdi>{{ $item->service->title }}</bdi></span>@endif
                                    <span class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[12.5px] text-muted">
                                        @if ($done)@include('partials.charged-mark', ['item' => $item])@else<span>{{ $item->service->frequency->label() }}</span>@endif
                                        @if ($item->attachments->isNotEmpty())<span class="inline-flex items-center gap-1"><x-icon name="note" :size="13" />{{ trans_choice(':count document|:count documents', $item->attachments->count()) }}</span>@endif
                                    </span>
                                </span>
                                <span class="shrink-0 text-end text-[13px]">
                                    @if ($cents !== null)<bdi dir="ltr" class="mb-0.5 block font-latin text-[15px] font-bold">{{ Money::format($cents) }}</bdi>@endif
                                    @if ($done)<span class="text-muted">{{ $item->done_on->translatedFormat('j M Y') }}</span>@else<x-due-date :date="$item->due_on" :overdue="$item->isOverdue()" :due="$item->isDue()" />@endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </div>
</div>
