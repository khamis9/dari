<?php

use App\Models\Charge;
use App\Models\MaintenanceRequest;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| One maintenance request, as anyone but the admin sees it: how far it is, what was asked, and the work's
| photos. The admin's notes and the cost are never here; the client who owns the property sees what they
| were charged for it, as on their property page.
*/
new #[Title('Maintenance request')] class extends Component {
    public MaintenanceRequest $maintenanceRequest;

    public function mount(MaintenanceRequest $maintenanceRequest): void
    {
        $this->authorize('view', $maintenanceRequest);

        $this->maintenanceRequest = $maintenanceRequest->load('property.building:id,name,union_responsible_id', 'requester:id,name,role');
    }

    #[Computed]
    public function photos()
    {
        return $this->maintenanceRequest->photos()->where('kind', 'request')->get();
    }

    /** What the property's own client was charged for this work; null for anyone else (tenants, contacts). */
    #[Computed]
    public function charge(): ?Charge
    {
        $request = $this->maintenanceRequest;

        if ($request->expense_id === null || ! Auth::user()->isClient() || (int) $request->property->owner_id !== Auth::id()) {
            return null;
        }

        return $request->property->charges()->where('expense_id', $request->expense_id)->first();
    }

    /**
     * Never another person's name, only what they are. The owners' union responsible is not told that a unit is
     * rented: a tenant's request comes "from the unit".
     */
    #[Computed]
    public function sentBy(): string
    {
        $request = $this->maintenanceRequest;
        $requester = $request->requester;

        return match (true) {
            $requester === null => __('Deleted account'),
            $requester->id === Auth::id() => __('You'),
            $requester->isTenant() && $request->property->owner_id !== Auth::id()
                && $request->building()?->union_responsible_id === Auth::id() => __('From the unit'),
            default => $request->requesterRole(),
        };
    }
}; ?>

@php
    $property = $maintenanceRequest->property;
    $place = MaintenanceRequest::placeLabel($property);
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('maintenance.index')" :label="__('Maintenance')"
               :crumbs="[[__('Maintenance'), route('maintenance.index')], [$maintenanceRequest->category->label().' · '.$place, null]]" />

    <div class="flex flex-col gap-[18px] pt-1">
        <header class="flex items-center gap-3.5">
            <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                <x-icon :name="$maintenanceRequest->category->icon()" :size="26" :stroke="1.8" />
            </span>
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]">{{ $maintenanceRequest->category->label() }}</h1>
                <p class="mt-[3px] text-[13.5px] text-muted"><bdi>{{ $place }}</bdi></p>
            </div>
        </header>

        <section class="rounded-[22px] bg-surface p-5 shadow-raised" aria-label="{{ __('Status') }}">
            <x-maintenance-steps :status="$maintenanceRequest->status" />

            @if ($maintenanceRequest->assigned_to)
                <div class="mt-4 flex items-start justify-between gap-4 border-t border-line pt-4" data-test="assigned-to">
                    <p class="shrink-0 text-[14px] text-muted">{{ __('Assigned to') }}</p>
                    <p class="min-w-0 text-end text-[15px] font-bold wrap-anywhere"><bdi>{{ $maintenanceRequest->assigned_to }}</bdi></p>
                </div>
            @endif

            @if ($this->charge)
                <a href="{{ route('client.expenses.show', [$property, $this->charge->expense_id]) }}" wire:navigate data-test="request-charge"
                   class="pressable mt-4 flex items-center justify-between gap-4 border-t border-line pt-4">
                    <span class="text-[14px] text-muted">{{ __('Charged to you') }}</span>
                    <span class="flex items-center gap-1.5 font-latin text-[16px] font-bold"><bdi dir="ltr">{{ Money::format($this->charge->amount_cents) }}</bdi><x-icon name="forward" :size="16" class="text-muted" /></span>
                </a>
            @endif
        </section>

        <section class="flex flex-col gap-3 rounded-[22px] bg-surface p-5 shadow-hairline" aria-label="{{ __('Description') }}">
            <p class="max-w-prose text-[15px] leading-[1.7] whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $maintenanceRequest->description }}</p>
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 border-t border-line pt-3 text-[13px]">
                <dt class="text-muted">{{ __('Sent') }}</dt>
                <dd class="text-end font-semibold">{{ $maintenanceRequest->created_at->timezone('Asia/Beirut')->translatedFormat('j F Y · H:i') }}</dd>
                <dt class="text-muted">{{ __('Sent by') }}</dt>
                <dd class="text-end font-semibold" data-test="sent-by">{{ $this->sentBy }}</dd>
                <dt class="text-muted">{{ __('Priority') }}</dt>
                <dd class="text-end font-semibold"><x-priority-label :priority="$maintenanceRequest->priority" /></dd>
            </dl>
        </section>

        @if ($this->photos->isNotEmpty())
            <x-photo-gallery :photos="$this->photos" />
        @endif

        <livewire:work-photos :maintenance-request="$maintenanceRequest" />
    </div>
</div>
