<?php

use App\Models\MaintenanceRequest;
use App\Models\Property;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Maintenance for those who ask for it (clients, tenants, building contacts): the requests they may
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
                    <x-request-card :request="$item" wire:key="request-{{ $item->id }}" />
                @endforeach
            </div>
        </section>
    @endforeach
</div>
