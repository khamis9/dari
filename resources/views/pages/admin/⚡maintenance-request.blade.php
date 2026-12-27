<?php

use App\Enums\MaintenanceStatus;
use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Notifications\MaintenanceStatusChanged;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| One maintenance request for the admin: what was asked, then its follow-up (status, who does the work, notes,
| cost), the cost's charge, and the photos of the work. Each status change notifies whoever sent it.
*/
new #[Title('Maintenance request')] class extends Component {
    public MaintenanceRequest $maintenanceRequest;

    public string $status = '';
    public string $assigned_to = '';
    public string $notes = '';
    public string $cost = '';

    public function mount(MaintenanceRequest $maintenanceRequest): void
    {
        $this->authorize('update', $maintenanceRequest);

        $this->maintenanceRequest = $maintenanceRequest->load('property.building:id,name', 'property.owner:id,name', 'requester', 'expense');
        $this->status = $maintenanceRequest->status->value;
        $this->assigned_to = (string) $maintenanceRequest->assigned_to;
        $this->notes = (string) $maintenanceRequest->notes;
        $this->cost = $maintenanceRequest->cost_cents === null ? '' : Money::toInput($maintenanceRequest->cost_cents);
    }

    #[Computed]
    public function photos()
    {
        return $this->maintenanceRequest->photos()->where('kind', 'request')->get();
    }

    /** One tap: the next status, with whatever is typed in the form. */
    public function advance(): void
    {
        $next = $this->maintenanceRequest->status->next();

        if ($next !== null) {
            $this->status = $next->value;
            $this->save();
        }
    }

    public function save(): void
    {
        $request = $this->maintenanceRequest;
        $this->authorize('update', $request);

        $this->assigned_to = trim($this->assigned_to);
        $this->notes = trim($this->notes);
        $this->cost = trim($this->cost);
        // Once charged, the amount is the expense's: it is changed there.
        $charged = $request->expense_id !== null;

        $this->validate([
            'status' => ['required', Rule::enum(MaintenanceStatus::class)],
            'assigned_to' => [Rule::requiredIf($this->status === MaintenanceStatus::Assigned->value), 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'cost' => ['nullable', function (string $attribute, mixed $value, Closure $fail) use ($charged): void {
                $cents = Money::parse((string) $value);

                if ($charged) {
                    return;
                }
                if ($cents === null || $cents <= 0) {
                    $fail(__('Enter an amount like 125 or 125.50.'));
                } elseif ($cents > 100_000_000) {
                    $fail(__('The amount cannot be more than $1,000,000.'));
                }
            }],
        ], ['assigned_to.required' => __('Type who it is assigned to.')], [
            'status' => __('Status'),
            'assigned_to' => __('Assigned to'),
            'notes' => __('Notes'),
            'cost' => __('Cost (USD)'),
        ]);

        $request->fill([
            'status' => $this->status,
            'assigned_to' => $this->assigned_to === '' ? null : $this->assigned_to,
            'notes' => $this->notes === '' ? null : $this->notes,
        ]);
        if (! $charged) {
            $request->cost_cents = $this->cost === '' ? null : Money::parse($this->cost);
        }
        $request->save();

        if ($request->wasChanged('status')) {
            MaintenanceStatusChanged::sendFor($request);
        }

        Flux::toast(variant: 'success', text: __('Saved.'));
    }
}; ?>

@php
    $property = $maintenanceRequest->property;
    $requester = $maintenanceRequest->requester;
    $expense = $maintenanceRequest->expense;
    $place = MaintenanceRequest::placeLabel($property);
    $propertyUrl = $property->isBuilding() ? route('admin.buildings.show', $property) : route('admin.properties.show', $property);
    $requesterUrl = match (true) {
        $requester?->isClient() => route('admin.clients.show', $requester),
        $requester?->isTenant() => route('admin.tenants.show', $requester),
        default => null,
    };
    $role = match (true) {
        $requester === null => null,
        $requester->isTenant() => __('Tenant'),
        $requester->isConcierge() => __('Building keeper'),
        default => __('Client'),
    };
    $next = $maintenanceRequest->status->next();
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.maintenance.index')" :label="__('Maintenance')"
               :crumbs="[[__('Maintenance'), route('admin.maintenance.index')], [$maintenanceRequest->category->label().' · '.$place, null]]" />

    <x-page-header :title="$maintenanceRequest->category->label()" :description="$place" class="mb-5 max-lg:hidden" />

    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <div class="flex min-w-0 flex-col gap-[18px] lg:gap-4">
            <header class="flex items-center gap-3.5 lg:hidden">
                <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                    <x-icon :name="$maintenanceRequest->category->icon()" :size="26" :stroke="1.8" />
                </span>
                <div class="min-w-0">
                    <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]">{{ $maintenanceRequest->category->label() }}</h1>
                    <p class="mt-[3px] text-[13.5px] text-muted"><bdi>{{ $place }}</bdi></p>
                </div>
            </header>

            <section class="flex flex-col gap-3 rounded-[22px] bg-surface p-5 shadow-hairline" aria-label="{{ __('Request') }}">
                <p class="text-[15px] leading-[1.7] whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $maintenanceRequest->description }}</p>
                <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2.5 border-t border-line pt-3.5 text-[13.5px]">
                    <dt class="text-muted">{{ __('Priority') }}</dt>
                    <dd class="text-end font-semibold"><x-priority-label :priority="$maintenanceRequest->priority" /></dd>
                    <dt class="text-muted">{{ __('Sent') }}</dt>
                    <dd class="text-end font-semibold">{{ $maintenanceRequest->created_at->timezone('Asia/Beirut')->translatedFormat('j F Y · H:i') }}</dd>
                    <dt class="text-muted">{{ __('Sent by') }}</dt>
                    <dd class="text-end font-semibold" data-test="sent-by">
                        @if ($requesterUrl)
                            <a href="{{ $requesterUrl }}" wire:navigate class="rounded-md underline decoration-border underline-offset-4 hover:decoration-fg"><bdi>{{ $requester->name }}</bdi></a>
                        @else
                            <bdi>{{ $requester?->name ?? __('Deleted account') }}</bdi>
                        @endif
                        @if ($requester)
                            <span class="mt-0.5 block text-[12.5px] font-normal text-muted">{{ $role }} · <a href="tel:+{{ $requester->whatsappPhone() }}"><bdi dir="ltr">{{ User::displayPhone($requester->phone) }}</bdi></a></span>
                        @endif
                    </dd>
                    <dt class="text-muted">{{ __('Property') }}</dt>
                    <dd class="text-end font-semibold"><a href="{{ $propertyUrl }}" wire:navigate class="rounded-md underline decoration-border underline-offset-4 hover:decoration-fg"><bdi>{{ $place }}</bdi></a></dd>
                </dl>
            </section>

            @if ($this->photos->isNotEmpty())
                <x-photo-gallery :photos="$this->photos" />
            @endif
        </div>

        <div class="flex min-w-0 flex-col gap-[18px] lg:gap-5">
            <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-raised" data-test="follow-up">
                <x-maintenance-steps :status="$maintenanceRequest->status" />

                @if ($next)
                    <x-button icon="check" wire:click="advance" wire:loading.attr="disabled" wire:target="advance, save" class="w-full" data-test="advance">{{ __('Mark as: :status', ['status' => $next->label()]) }}</x-button>
                @endif

                <div class="grid gap-5 border-t border-line pt-5 sm:grid-cols-2">
                    <flux:select wire:model="status" :label="__('Status')" data-test="status">
                        @foreach (MaintenanceStatus::cases() as $case)
                            <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:input wire:model="cost" :label="__('Cost (USD)')" inputmode="decimal" dir="ltr" placeholder="0.00" :disabled="$expense !== null" data-test="cost" />
                </div>

                <flux:input wire:model="assigned_to" :label="__('Assigned to')" :placeholder="__('Staff or an outside provider')" autocomplete="off"
                            :description="__('Shown to the person who sent the request.')" data-test="assignee" />

                <flux:textarea wire:model="notes" :label="__('Notes')" :description="__('Only admins see these notes.')" rows="3" />

                <x-button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="advance, save" data-test="save">{{ __('Save') }}</x-button>
            </form>

            {{-- The cost as a charge: an expense split across the building, or charged in full to the one property. --}}
            @if ($expense)
                <a href="{{ route('admin.expenses.show', $expense) }}" wire:navigate data-test="charged"
                   class="pressable flex items-center gap-3 rounded-[20px] bg-surface p-4 shadow-hairline">
                    <x-history-icon />
                    <span class="min-w-0 flex-1">
                        <span class="block text-[12.5px] text-muted">{{ __('Charged') }} · {{ $expense->expense_date->translatedFormat('j M Y') }}</span>
                        <span class="block truncate text-[15px] font-bold"><bdi>{{ $expense->title }}</bdi></span>
                    </span>
                    <bdi dir="ltr" class="shrink-0 font-latin text-[15px] font-bold">{{ Money::format($expense->amount_cents) }}</bdi>
                    <x-icon name="forward" :size="18" class="text-muted" />
                </a>
            @elseif ($maintenanceRequest->canBeCharged())
                <section class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-5 shadow-hairline" data-test="charge-card">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-[16px] font-bold">{{ __('Cost') }}</h2>
                        <bdi dir="ltr" class="font-latin text-[20px] font-extrabold">{{ Money::format($maintenanceRequest->cost_cents) }}</bdi>
                    </div>
                    <p class="text-[13.5px] leading-relaxed text-muted">
                        {{ $property->isBuilding()
                            ? __('Not charged yet. Charge it to the building’s units, by area or manually.')
                            : __('Not charged yet. The whole amount is charged to :property.', ['property' => $place]) }}
                    </p>
                    <x-button variant="gold" icon="receipt" :href="route('admin.maintenance.charge', $maintenanceRequest)" data-test="charge-cost">{{ __('Charge the cost') }}</x-button>
                </section>
            @endif

            <livewire:work-photos :maintenance-request="$maintenanceRequest" />
        </div>
    </div>
</div>
