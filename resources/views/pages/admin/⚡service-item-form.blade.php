<?php

use App\Enums\ServiceFrequency;
use App\Livewire\Concerns\PicksDocuments;
use App\Models\Attachment;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Notifications\NewExpense;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Record that a service was done (or a follow-up payment made): when, the amount, documents, whether to charge it
| to the client, and the next date. Opened on something already recorded, it corrects it, charges it or removes it.
| One property is charged in full here; a building's cost goes on to the expense form, to be split.
*/
new #[Title('Service')] class extends Component {
    use PicksDocuments;

    #[Locked]
    public Service $service;

    /** The open item being recorded (none for something done on request), or the recorded one being corrected. */
    #[Locked]
    public ?ServiceItem $item = null;

    /** Correcting what was recorded, rather than recording. */
    #[Locked]
    public bool $editing = false;

    public string $done_on = '';
    public string $amount = '';
    public string $notes = '';
    public string $next_on = '';

    public bool $charge = false;
    public string $charge_to = '';

    public function mount(?Service $service = null, ?ServiceItem $serviceItem = null): void
    {
        $this->editing = $serviceItem?->exists ?? false;
        $this->service = $this->editing ? $serviceItem->service : $service;

        $this->authorize('update', $this->service);

        if ($this->editing) {
            // Still to be done: it is recorded from its service.
            abort_if($serviceItem->isOpen(), 404);
            $this->item = $serviceItem;
        } else {
            abort_unless($this->service->status->isActive(), 404);
            $this->item = $this->service->openItem;
            abort_unless($this->item !== null || $this->service->frequency === ServiceFrequency::OnRequest, 404);
        }

        $cents = $this->editing ? $this->item->amount_cents : $this->service->cost_cents;

        $this->amount = $cents === null ? '' : Money::toInput($cents);
        $this->notes = (string) $this->item?->notes;
        // The manager works in Beirut: "today" is his day, not UTC's.
        $this->done_on = $this->editing ? $this->item->done_on->toDateString() : now('Asia/Beirut')->toDateString();
        $this->charge_to = $this->chargeable->count() === 1 ? (string) $this->chargeable->first()->id : '';

        if (! $this->editing) {
            $this->charge = $this->service->type->isPayment() && $this->chargeable->isNotEmpty();
            $this->next_on = (string) $this->suggestedNext()?->toDateString();
        }
    }

    private function suggestedNext(): ?CarbonImmutable
    {
        return $this->item?->due_on === null ? null : $this->service->nextDateAfter(CarbonImmutable::instance($this->item->due_on));
    }

    /** What the amount can be charged to: the service's property, or the client's when it is not for one. */
    #[Computed]
    public function chargeable()
    {
        return $this->service->chargeableProperties()->with('building:id,name')->orderBy('building_id')->orderBy('name')->get();
    }

    /** A building's cost is split across its units, in the expense form. */
    #[Computed]
    public function forBuilding(): bool
    {
        return (bool) $this->service->property?->isBuilding();
    }

    protected function savedDocumentCount(): int
    {
        return $this->item?->attachments()->count() ?? 0;
    }

    public function save(): void
    {
        $this->authorize('update', $this->service);

        $this->amount = trim($this->amount);
        $this->notes = trim($this->notes);

        $payment = $this->service->type->isPayment();
        $charged = $this->item?->expense_id !== null;
        $chargeNow = ! $this->editing && $this->charge;
        $scheduled = ! $this->editing && $this->service->frequency->isScheduled();

        $this->validate([
            'done_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Beirut')->toDateString()],
            'amount' => $charged ? [] : [Rule::requiredIf($payment || $chargeNow), 'nullable', $this->amountRule(...)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'next_on' => $scheduled ? ['required', 'date_format:Y-m-d', ...($this->item?->due_on ? ['after:'.$this->item->due_on->toDateString()] : [])] : [],
            'charge_to' => $chargeNow ? $this->chargeToRules() : [],
            ...$this->documentRules(),
        ], [
            'done_on.before_or_equal' => __('The date cannot be in the future.'),
            'next_on.after' => __('The next date must be after the one being recorded.'),
            'charge_to.required' => __('Choose the property to charge.'),
        ], [
            'done_on' => $payment ? __('Paid on') : __('Done on'),
            'amount' => __('Amount (USD)'),
            'notes' => __('Notes'),
            'next_on' => __('Next date'),
            'charge_to' => __('Property'),
        ]);

        $cents = $this->amount === '' ? null : Money::parse($this->amount);
        $notes = $this->notes === '' ? null : $this->notes;

        if ($this->editing) {
            DB::transaction(function () use ($cents, $notes): void {
                $item = ServiceItem::query()->lockForUpdate()->findOrFail($this->item->id);
                $item->fill(['done_on' => $this->done_on, 'notes' => $notes]);
                // Once charged, the amount is the expense's: it is changed there.
                if ($item->expense_id === null) {
                    $item->amount_cents = $cents;
                }
                $item->save();
            });

            $this->redirectRoute('admin.services.show', $this->service, navigate: true);

            return;
        }

        $item = DB::transaction(function () use ($cents, $notes, $chargeNow, $scheduled): ?ServiceItem {
            $item = $this->service->record(
                $this->item?->id,
                ['done_on' => $this->done_on, 'amount_cents' => $cents, 'notes' => $notes],
                $scheduled ? $this->next_on : null,
                $chargeNow && ! $this->forBuilding ? $this->chargeable->find((int) $this->charge_to) : null,
            );
            $item?->attachFiles($this->documents);

            return $item;
        });

        // By another admin meanwhile: nothing changed.
        if ($item === null) {
            throw ValidationException::withMessages(['done_on' => __('This was already recorded.')]);
        }

        $chargeNow && $this->forBuilding
            ? $this->redirectRoute('admin.service-items.charge', $item, navigate: true)
            : $this->redirectRoute('admin.services.show', $this->service, navigate: true);
    }

    /** Charge what was recorded before without charging it. */
    public function chargeNow(): void
    {
        $this->authorize('update', $this->service);
        abort_unless($this->editing && ! $this->forBuilding, 404);

        $this->validate(['charge_to' => $this->chargeToRules()], ['charge_to.required' => __('Choose the property to charge.')], ['charge_to' => __('Property')]);

        $expense = DB::transaction(function () {
            $item = ServiceItem::query()->lockForUpdate()->findOrFail($this->item->id);

            return $item->canBeCharged() ? $item->chargeInFull($this->chargeable->find((int) $this->charge_to)) : null;
        });

        if ($expense !== null) {
            NewExpense::sendFor($expense);
        }

        $this->redirectRoute('admin.services.show', $this->service, navigate: true);
    }

    /** What was recorded was a mistake. */
    public function delete(): void
    {
        $this->authorize('update', $this->service);
        abort_unless($this->editing && $this->item->fresh()?->expense_id === null, 403);

        Flux::modal('delete-record')->close();

        $this->item->removeRecord();

        $this->redirectRoute('admin.services.show', $this->service, navigate: true);
    }

    private function amountRule(string $attribute, mixed $value, Closure $fail): void
    {
        $cents = Money::parse((string) $value);

        if ($cents === null || $cents <= 0) {
            $fail(__('Enter an amount like 125 or 125.50.'));
        } elseif ($cents > 100_000_000) {
            $fail(__('The amount cannot be more than $1,000,000.'));
        }
    }

    private function chargeToRules(): array
    {
        return ['required', Rule::in($this->chargeable->modelKeys())];
    }
}; ?>

@php
    $payment = $service->type->isPayment();
    $expense = $editing ? $item->expense : null;
    $back = route('admin.services.show', $service);
    $heading = $editing ? ($payment ? __('Edit payment') : __('Edit record')) : ($payment ? __('Record as paid') : __('Mark as done'));
    $chargeable = $this->chargeable;
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="$service->displayTitle()"
               :crumbs="[[__('Services'), route('admin.services.index')], [$service->displayTitle(), $back], [$heading, null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$heading">
            <x-slot:description>
                <bdi>{{ $service->displayTitle() }}</bdi> · <x-service-place :service="$service" />
                @if ($item?->due_on)<span class="mt-1 block">{{ __('Due :date', ['date' => $item->due_on->translatedFormat('j M Y')]) }}</span>@endif
                @if ($editing && $item->recordedBy)<span class="mt-1 block" data-test="recorded-by">{!! __('Recorded by :name', ['name' => '<bdi>'.e($item->recordedBy->name).'</bdi>']) !!}</span>@endif
            </x-slot:description>
        </x-page-header>

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline" data-test="record-form">
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="amount" :label="$payment ? __('Amount (USD)') : __('Cost (USD)')" inputmode="decimal" dir="ltr" placeholder="0.00" :required="$payment" :disabled="$expense !== null" data-test="amount" />
                <flux:input wire:model="done_on" :label="$payment ? __('Paid on') : __('Done on')" type="date" required dir="ltr" class="min-w-0" data-test="done-on" />
            </div>

            @unless ($editing)
                {{-- Charge it to the client: in full to one property, or split from the expense form for a building. --}}
                @if ($chargeable->isEmpty())
                    <p class="text-[13.5px] leading-relaxed text-muted" data-test="not-chargeable">{{ __('This client has no property yet, so it cannot be charged to them.') }}</p>
                @else
                    <div class="flex flex-col gap-3 rounded-[16px] bg-segment/60 p-3.5 dark:bg-[#262626]">
                        <label class="flex min-h-11 cursor-pointer items-center gap-3">
                            <input type="checkbox" wire:model.live="charge" class="size-6 shrink-0 accent-gold" data-test="charge">
                            <span class="min-w-0">
                                <span class="block text-[14.5px] font-bold">{{ $this->forBuilding ? __('Charge it to the units') : __('Charge it to the client') }}</span>
                                <span class="mt-0.5 block text-[12.5px] leading-relaxed text-muted">
                                    @if ($this->forBuilding)
                                        {{ __('Next, choose how to split it across the building’s units.') }}
                                    @elseif ($chargeable->count() === 1)
                                        {{ __('The whole amount is charged to :property.', ['property' => $chargeable->first()->fullLabel()]) }}
                                    @else
                                        {{ __('The whole amount is charged to one of their properties.') }}
                                    @endif
                                </span>
                            </span>
                        </label>
                        @if ($charge && $chargeable->count() > 1)
                            <flux:select wire:model="charge_to" :label="__('Property')" data-test="charge-to">
                                <flux:select.option value="">{{ __('Choose a property') }}</flux:select.option>
                                @foreach ($chargeable as $option)
                                    <flux:select.option value="{{ $option->id }}">{{ $option->fullLabel() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                    </div>
                @endif

                @if ($service->frequency->isScheduled())
                    <flux:input wire:model="next_on" type="date" required dir="ltr" class="min-w-0" :label="__('Next date')"
                                :description="__(':frequency. Change it if the next time is different.', ['frequency' => $service->frequency->label()])" data-test="next-on" />
                @endif
            @endunless

            <flux:textarea wire:model="notes" :label="__('Notes')" :description="__('Only admins see these notes.')" rows="3" />

            @unless ($editing)
                @if ($item && $item->attachments->isNotEmpty())
                    <div class="-mb-2">
                        <p class="text-sm font-medium text-fg">{{ __('Documents') }}</p>
                        <x-attachment-list :attachments="$item->attachments" />
                    </div>
                @endif
                <x-document-field :documents="$documents" :label="$item?->attachments->isNotEmpty() ? null : __('Documents')"
                                  :hint="__('PDF or photos, :mb MB each at most. Only admins see them.', ['mb' => Attachment::MAX_KB / 1024])"
                                  :full="($item?->attachments->count() ?? 0) + count($documents) >= Attachment::MAX_FILES" />
            @endunless

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" :variant="$payment && ! $editing ? 'gold' : 'black'" class="flex-1" wire:loading.attr="disabled" wire:target="save, pickedDocuments" data-test="save">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="$back">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($editing)
            @if ($expense)
                <a href="{{ route('admin.expenses.show', $expense) }}" wire:navigate data-test="charged" class="pressable flex items-center gap-3 rounded-[20px] bg-surface p-4 shadow-hairline">
                    <x-history-icon />
                    <span class="min-w-0 flex-1">
                        <span class="block text-[12.5px] text-muted">{{ __('Charged') }} · {{ $expense->expense_date->translatedFormat('j M Y') }}</span>
                        <span class="block truncate text-[15px] font-bold"><bdi>{{ $expense->title }}</bdi></span>
                    </span>
                    <bdi dir="ltr" class="shrink-0 font-latin text-[15px] font-bold">{{ Money::format($expense->amount_cents) }}</bdi>
                    <x-icon name="forward" :size="18" class="text-muted" />
                </a>
            @elseif ($item->canBeCharged() && $chargeable->isNotEmpty())
                <section class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-5 shadow-hairline" data-test="charge-card">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-[16px] font-bold">{{ __('Not charged yet') }}</h2>
                        <bdi dir="ltr" class="font-latin text-[20px] font-extrabold">{{ Money::format($item->amount_cents) }}</bdi>
                    </div>
                    @if ($this->forBuilding)
                        <p class="text-[13.5px] leading-relaxed text-muted">{{ __('Charge it to the building’s units, by area or manually.') }}</p>
                        <x-button variant="gold" icon="receipt" :href="route('admin.service-items.charge', $item)" data-test="charge-cost">{{ __('Charge the cost') }}</x-button>
                    @else
                        @if ($chargeable->count() > 1)
                            <flux:select wire:model="charge_to" :label="__('Property')" data-test="charge-to">
                                <flux:select.option value="">{{ __('Choose a property') }}</flux:select.option>
                                @foreach ($chargeable as $option)
                                    <flux:select.option value="{{ $option->id }}">{{ $option->fullLabel() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @else
                            <p class="text-[13.5px] leading-relaxed text-muted">{{ __('The whole amount is charged to :property.', ['property' => $chargeable->first()->fullLabel()]) }}</p>
                        @endif
                        <x-button variant="gold" icon="receipt" wire:click="chargeNow" wire:loading.attr="disabled" wire:target="chargeNow" data-test="charge-cost">{{ __('Charge the cost') }}</x-button>
                    @endif
                </section>
            @endif

            <livewire:attachments :record="$item" wire:key="item-documents-{{ $item->id }}" />

            @if ($expense)
                <p class="text-center text-[13.5px] leading-relaxed text-balance text-muted" data-test="cannot-delete">{{ __('It was charged to the client. To remove it, or change the amount, open the expense first.') }}</p>
            @else
                <x-delete-action name="delete-record" :label="__('Remove this record')" :heading="__('Remove this record?')"
                                 :text="__('Its amount, notes and documents are deleted. This cannot be undone.')" />
            @endif
        @endif
    </div>
</div>
