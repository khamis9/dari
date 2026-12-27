<?php

use App\Enums\ServiceFrequency;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Support\Money;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| One service: what is due next (with the button that records it), its details and documents, then each time it
| was done, with the amount, the documents and whether it was charged to the client.
*/
new #[Title('Service')] class extends Component {
    #[Locked]
    public Service $service;

    public function mount(Service $service): void
    {
        $this->authorize('view', $service);

        $this->service = $service->load('property.building:id,name', 'property.owner:id,name', 'client:id,name', 'openItem');
    }

    /** Each time it was done, the latest first. */
    #[Computed]
    public function done()
    {
        return $this->service->items()->whereNotNull('done_on')
            ->withCount('attachments')
            ->orderByDesc('done_on')->orderByDesc('id')
            ->get();
    }

    /** Started, stopped or taken up again. "Completed" follows from recording a one-time service (or the edit form). */
    public function setStatus(string $status): void
    {
        $this->authorize('update', $this->service);

        $to = ServiceStatus::tryFrom($status);
        $allowed = match ($this->service->status) {
            ServiceStatus::Planned => [ServiceStatus::InProgress, ServiceStatus::Cancelled],
            ServiceStatus::InProgress => [ServiceStatus::Planned, ServiceStatus::Cancelled],
            ServiceStatus::Cancelled => [ServiceStatus::Planned],
            ServiceStatus::Completed => [],
        };

        if ($to === null || ! in_array($to, $allowed, true)) {
            return;
        }

        $this->service->update(['status' => $to]);
        $this->service->load('openItem');

        Flux::toast(variant: 'success', text: __('Saved.'));
    }
}; ?>

@php
    $property = $service->property;
    $client = $service->forClient();
    $payment = $service->type->isPayment();
    $active = $service->status->isActive();
    $item = $active ? $service->openItem?->setRelation('service', $service) : null;
    $canRecord = $active && ($item !== null || $service->frequency === ServiceFrequency::OnRequest);
    $edit = route('admin.services.edit', $service);
    $propertyUrl = $property ? ($property->isBuilding() ? route('admin.buildings.show', $property) : route('admin.properties.show', $property)) : null;
    $recorded = $this->done;
    $link = 'rounded-md underline decoration-border underline-offset-4 hover:decoration-fg';
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.services.index')" :label="__('Services')"
               :crumbs="[[__('Services'), route('admin.services.index')], [$service->displayTitle(), null]]">
        <x-button variant="link" size="sm" :href="$edit">{{ __('Edit') }}</x-button>
    </x-top-bar>

    <x-page-header :title="$service->displayTitle()" class="mb-5 max-lg:hidden">
        <x-slot:description><x-service-place :service="$service" /></x-slot:description>
        <x-button variant="link" size="sm" :href="$edit">{{ __('Edit') }}</x-button>
    </x-page-header>

    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <div class="flex min-w-0 flex-col gap-[18px] lg:gap-4">
            <header class="flex items-center gap-3.5 lg:hidden">
                <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                    <x-icon :name="$service->type->icon()" :size="26" :stroke="1.8" />
                </span>
                <div class="min-w-0">
                    <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $service->displayTitle() }}</bdi></h1>
                    <p class="mt-[3px] text-[13.5px] text-muted"><x-service-place :service="$service" /></p>
                </div>
            </header>

            {{-- What comes next, and the button that records it. --}}
            <section class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-raised" data-test="next-item">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[13px] font-medium text-muted">{{ $item ? ($payment ? __('To pay by') : __('Next date')) : __('Status') }}</p>
                        <p class="mt-1 text-[22px] font-extrabold ltr:tracking-[-0.4px] rtl:font-bold">
                            @if ($item)
                                <x-due-date :date="$item->due_on" :overdue="$item->isOverdue()" />
                            @else
                                {{ $active ? __('No date planned') : $service->status->label() }}
                            @endif
                        </p>
                        @if ($item && $item->expectedCents() !== null)
                            <p class="mt-1 text-[13.5px] text-muted">{{ __('Usual cost') }}: <bdi dir="ltr" class="font-latin font-semibold text-fg">{{ Money::format($item->expectedCents()) }}</bdi></p>
                        @endif
                    </div>
                    <x-service-chip :status="$service->status" class="mt-0.5" />
                </div>

                @if ($canRecord)
                    <x-button :variant="$payment ? 'gold' : 'black'" size="lg" :icon="$payment ? 'cash' : 'check'" :href="route('admin.services.record', $service)" data-test="record">{{ $payment ? __('Record as paid') : __('Mark as done') }}</x-button>
                @endif

                <div class="-my-1 flex flex-wrap justify-center gap-x-1">
                    @if ($service->status === ServiceStatus::Planned)
                        <x-button variant="link" size="sm" wire:click="setStatus('in_progress')" data-test="start">{{ __('Mark as in progress') }}</x-button>
                    @elseif ($service->status === ServiceStatus::InProgress)
                        <x-button variant="link" size="sm" wire:click="setStatus('planned')" data-test="back-to-planned">{{ __('Back to planned') }}</x-button>
                    @elseif ($service->status === ServiceStatus::Cancelled)
                        <x-button variant="link" size="sm" wire:click="setStatus('planned')" data-test="reactivate">{{ __('Take it up again') }}</x-button>
                    @endif
                    @if ($active)
                        <x-button variant="link" size="sm" wire:click="setStatus('cancelled')" wire:confirm="{{ __('Cancel this service? Nothing falls due any more. What was recorded stays.') }}" data-test="cancel-service">{{ __('Cancel service') }}</x-button>
                    @endif
                </div>

                @if ($item)
                    <div class="border-t border-line pt-4">
                        <livewire:attachments :record="$item" inside :heading="$payment ? __('Documents of this payment') : __('Documents of this time')" wire:key="open-item-{{ $item->id }}" />
                    </div>
                @endif
            </section>

            <section class="flex flex-col gap-2 rounded-[22px] bg-surface p-5 shadow-hairline" aria-labelledby="service-details" data-test="service-details">
                <h2 id="service-details" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Details') }}</h2>
                <dl class="divide-y divide-line text-[14px] [&>div]:flex [&>div]:min-h-10 [&>div]:items-center [&>div]:justify-between [&>div]:gap-4 [&>div]:py-2 [&_dd]:min-w-0 [&_dd]:text-end [&_dd]:font-semibold [&_dt]:shrink-0 [&_dt]:text-[13.5px] [&_dt]:text-muted">
                    <div><dt>{{ __('Type') }}</dt><dd>{{ $service->type->label() }} · {{ $service->subtype->label() }}</dd></div>
                    @if ($property)
                        <div><dt>{{ __('Property') }}</dt><dd><a href="{{ $propertyUrl }}" wire:navigate class="{{ $link }}"><x-service-place :service="$service" /></a></dd></div>
                    @endif
                    @if ($client)
                        <div><dt>{{ __('Client') }}</dt><dd><a href="{{ route('admin.clients.show', $client) }}" wire:navigate class="{{ $link }}"><bdi>{{ $client->name }}</bdi></a></dd></div>
                    @endif
                    <div><dt>{{ __('How often') }}</dt><dd>{{ $service->frequency->label() }}</dd></div>
                    <div><dt>{{ __('Usual cost') }}</dt><dd>@if ($service->cost_cents !== null)<bdi dir="ltr" class="font-latin">{{ Money::format($service->cost_cents) }}</bdi>@else<span class="font-normal text-muted">{{ __('Not set') }}</span>@endif</dd></div>
                </dl>
                @if (filled($service->notes))
                    <p class="rounded-[14px] bg-segment/60 px-3.5 py-3 text-[14px] leading-relaxed whitespace-pre-line text-fg-2 wrap-anywhere dark:bg-[#262626]" dir="auto">{{ $service->notes }}</p>
                @endif
            </section>
        </div>

        <div class="flex min-w-0 flex-col gap-[18px] lg:gap-5">
            <section class="flex flex-col gap-2.5" aria-labelledby="service-history" data-test="service-history">
                <h2 id="service-history" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ $payment ? __('Paid (history)') : __('Done (history)') }}</h2>

                @if ($recorded->isEmpty())
                    <x-empty-state icon="clock">{{ __('Nothing recorded yet.') }}</x-empty-state>
                @else
                    <x-data-table query="''" :label="__('History')" class="max-lg:hidden">
                        <x-slot:head>
                            <x-th>{{ $payment ? __('Paid on') : __('Done on') }}</x-th>
                            <x-th>{{ __('Notes') }}</x-th>
                            <x-th>{{ __('Documents (count)') }}</x-th>
                            <x-th>{{ __('Charged') }}</x-th>
                            <x-th end>{{ __('Amount') }}</x-th>
                        </x-slot:head>
                        @foreach ($recorded as $row)
                            <x-tr wire:key="done-row-{{ $row->id }}" :href="route('admin.service-items.edit', $row)" data-test="done-row">
                                <td class="whitespace-nowrap">
                                    <a href="{{ route('admin.service-items.edit', $row) }}" wire:navigate class="rounded-md font-semibold hover:underline">{{ $row->done_on->translatedFormat('j M Y') }}</a>
                                    @if ($row->due_on)<span class="mt-0.5 block text-[12.5px] text-muted">{{ __('Due :date', ['date' => $row->due_on->translatedFormat('j M Y')]) }}</span>@endif
                                </td>
                                <td class="text-fg-2"><span class="line-clamp-2 wrap-anywhere" dir="auto">{{ $row->notes ?? '—' }}</span></td>
                                <td class="whitespace-nowrap text-fg-2">@if ($row->attachments_count)<span class="inline-flex items-center gap-1.5"><x-icon name="note" :size="15" class="text-muted" />{{ $row->attachments_count }}</span>@else<span class="text-muted">—</span>@endif</td>
                                <td class="whitespace-nowrap">@include('partials.charged-mark', ['item' => $row])</td>
                                <td class="text-end font-latin font-bold whitespace-nowrap">@if ($row->amount_cents !== null)<bdi dir="ltr">{{ Money::format($row->amount_cents) }}</bdi>@else<span class="font-normal text-muted">—</span>@endif</td>
                            </x-tr>
                        @endforeach
                    </x-data-table>

                    <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                        @foreach ($recorded as $row)
                            <li wire:key="done-{{ $row->id }}">
                                <a href="{{ route('admin.service-items.edit', $row) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]" data-test="done-item">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-ok-tint text-ok" aria-hidden="true"><x-icon name="check" :size="18" :stroke="2.2" /></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[14.5px] font-semibold">{{ $row->done_on->translatedFormat('j M Y') }}</span>
                                        <span class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-[12.5px] text-muted">
                                            @include('partials.charged-mark', ['item' => $row])
                                            @if ($row->attachments_count)<span class="inline-flex items-center gap-1"><x-icon name="note" :size="13" />{{ trans_choice(':count document|:count documents', $row->attachments_count) }}</span>@endif
                                        </span>
                                        @if (filled($row->notes))<span class="mt-0.5 line-clamp-1 text-[12.5px] text-muted wrap-anywhere" dir="auto">{{ $row->notes }}</span>@endif
                                    </span>
                                    @if ($row->amount_cents !== null)<bdi dir="ltr" class="shrink-0 font-latin text-[15px] font-bold">{{ Money::format($row->amount_cents) }}</bdi>@endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <livewire:attachments :record="$service" wire:key="service-documents" />
        </div>
    </div>
</div>
