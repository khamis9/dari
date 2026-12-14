<?php

use App\Enums\MaintenancePriority;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Maintenance for those who ask for it (clients, tenants, concierges, representatives): the requests they may
| see, the open ones first. Nothing about costs.
*/
new #[Title('Maintenance')] class extends Component {
    #[Computed]
    public function requests()
    {
        return MaintenanceRequest::query()
            ->visibleTo(Auth::user())
            // Never loaded here: the notes and the cost are the admin's.
            ->select('id', 'property_id', 'category', 'priority', 'description', 'status', 'created_at')
            ->with('property:id,type,building_id,name', 'property.building:id,name')
            ->orderByDesc('id')
            ->get();
    }

    #[Computed]
    public function canRequest(): bool
    {
        return Property::query()->reportableBy(Auth::user())->exists();
    }
}; ?>

@php
    [$open, $done] = $this->requests->partition(fn ($r) => $r->status->isOpen());
    $groups = array_filter([[__('Open requests'), $open], [__('Done'), $done]], fn ($group) => $group[1]->isNotEmpty());
@endphp

<div class="flex flex-col gap-5 leading-[normal]">
    <x-page-header :title="__('Maintenance')" class="[&>div:first-child]:basis-32">
        @if ($this->canRequest)
            <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('maintenance.create')" data-test="new-request" aria-label="{{ __('New request') }}">
                <span class="lg:hidden">{{ __('Add') }}</span><span class="max-lg:hidden">{{ __('New request') }}</span>
            </x-button>
        @endif
    </x-page-header>

    @if ($this->requests->isEmpty())
        <x-empty-state icon="wrench">{{ $this->canRequest ? __('No requests yet. Tell us what needs fixing.') : __('No property is linked to your account at the moment.') }}</x-empty-state>
    @endif

    @foreach ($groups as [$heading, $requests])
        <section class="flex flex-col gap-3" aria-label="{{ $heading }}">
            <h2 class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ $heading }}</h2>
            <div class="grid gap-3 lg:grid-cols-2 lg:gap-4">
                @foreach ($requests as $item)
                    <a href="{{ route('maintenance.show', $item) }}" wire:navigate wire:key="request-{{ $item->id }}" data-test="request-card"
                       class="pressable flex min-w-0 items-start gap-3 rounded-[18px] bg-surface p-4 shadow-hairline">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-[13px] bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$item->category->icon()" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2.5">
                                <p class="min-w-0 truncate text-[15.5px] font-bold">{{ $item->category->label() }}</p>
                                <x-maintenance-chip :status="$item->status" />
                            </div>
                            <p class="mt-1 truncate text-[13px] font-semibold text-fg-2"><bdi>{{ MaintenanceRequest::placeLabel($item->property) }}</bdi></p>
                            <p class="mt-1 line-clamp-2 text-[14px] leading-[1.6] text-fg-2 wrap-anywhere" dir="auto">{{ $item->description }}</p>
                            <p class="mt-1.5 flex items-center gap-1.5 text-[12.5px] text-muted">
                                <span>{{ $item->created_at->timezone('Asia/Beirut')->translatedFormat('j F Y') }}</span>
                                @if ($item->priority === MaintenancePriority::Urgent)
                                    <span aria-hidden="true">·</span>
                                    <x-priority-label :priority="$item->priority" />
                                @endif
                            </p>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
