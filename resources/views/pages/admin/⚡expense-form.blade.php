<?php

use App\Enums\SplitMode;
use App\Models\Expense;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\ServiceItem;
use App\Notifications\NewExpense;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Add or edit an expense: a building's (split across its units, by area or manually) or a standalone
| property's (charged to it in full; a yearly fee is one of those, on the client's chosen property).
| Opened from a maintenance request, it charges that request's cost: across the building, or in full to its
| one property (a unit too). Opened from a service that was done for a building, it splits what that cost.
*/
new #[Title('Expense')] class extends Component {
    /** A building, or the property charged in full. */
    public Property $property;
    public ?Expense $expense = null;

    /** Set when the cost of a maintenance request is being charged. */
    #[Locked]
    public ?MaintenanceRequest $maintenanceRequest = null;

    /** Set when what a building's service cost is being charged. */
    #[Locked]
    public ?ServiceItem $serviceItem = null;

    public string $title = '';
    public string $split_mode = 'area';
    /** By area: the total to split. */
    public string $amount = '';
    /** Manual: ids of the picked units, and the amount typed for each (by unit id). */
    public array $chosen = [];
    public array $amounts = [];
    public string $expense_date = '';
    public string $notes = '';

    public function mount(?Property $property = null, ?Expense $expense = null, ?MaintenanceRequest $maintenanceRequest = null, ?ServiceItem $serviceItem = null): void
    {
        $expense?->exists ? $this->authorize('update', $expense) : $this->authorize('create', Expense::class);

        if ($expense?->exists) {
            $this->expense = $expense;
            $this->property = $expense->property;
            $this->title = $expense->title;
            $this->split_mode = $expense->split_mode->value;
            $this->amount = Money::toInput($expense->amount_cents);
            if ($expense->isManual()) {
                $this->amounts = $expense->charges()->pluck('amount_cents', 'property_id')->map(Money::toInput(...))->all();
            }
            $this->expense_date = $expense->expense_date->toDateString();
            $this->notes = (string) $expense->notes;
        } else {
            if ($maintenanceRequest?->exists) {
                $this->authorize('update', $maintenanceRequest);
                abort_unless($maintenanceRequest->canBeCharged(), 404);
                $this->maintenanceRequest = $maintenanceRequest;
                $property = $maintenanceRequest->property;
                $this->title = __('Maintenance').' - '.$maintenanceRequest->category->label();
                $this->amount = Money::toInput($maintenanceRequest->cost_cents);
            } elseif ($serviceItem?->exists) {
                $this->authorize('update', $serviceItem->service);
                // One property is charged in full where it is recorded; only a building's cost is split here.
                abort_unless($serviceItem->canBeCharged() && $serviceItem->service->property?->isBuilding(), 404);
                $this->serviceItem = $serviceItem;
                $property = $serviceItem->service->property;
                $this->title = $serviceItem->service->displayTitle();
                $this->amount = Money::toInput($serviceItem->amount_cents);
            } else {
                // A unit's expenses are its building's (a yearly fee is charged from the client's page).
                abort_if($property->isUnit(), 404);
            }
            $this->property = $property;
            // The manager works in Beirut: "today" is his day, not UTC's.
            $this->expense_date = $this->serviceItem?->done_on->toDateString() ?? now('Asia/Beirut')->toDateString();
        }
    }

    /** Charged in full to one property: no split. */
    #[Computed]
    public function isDirect(): bool
    {
        return ! $this->property->isBuilding();
    }

    #[Computed]
    public function hasUnits(): bool
    {
        return $this->isDirect || $this->property->units()->exists();
    }

    /** The split mode is chosen when the expense is added, then fixed. */
    #[Computed]
    public function isManual(): bool
    {
        if ($this->isDirect) {
            return false;
        }

        return $this->expense ? $this->expense->isManual() : $this->split_mode === SplitMode::Manual->value;
    }

    /** Manual split: the units to pick from. When editing, only those originally charged. */
    #[Computed]
    public function manualApartments()
    {
        $query = $this->expense
            ? Property::whereIn('id', $this->expense->charges()->select('property_id'))
            : $this->property->units();

        return $query->with('owner:id,name')->get()
            ->sortBy([fn (Property $a, Property $b) => [$a->floor, $a->name] <=> [$b->floor, $b->name]])
            ->values();
    }

    /**
     * Manual split: the units that will be charged (when editing, all those originally charged).
     * Never taken from the browser as they are: only ids from manualApartments.
     *
     * @return list<int>
     */
    #[Computed]
    public function chargedIds(): array
    {
        $ids = $this->manualApartments->modelKeys();

        return $this->expense ? $ids : array_values(array_intersect($ids, array_map('intval', array_filter($this->chosen, 'is_numeric'))));
    }

    /** The running total of what has been typed so far. */
    #[Computed]
    public function manualTotalCents(): int
    {
        return array_sum(array_map($this->typedCents(...), $this->chargedIds));
    }

    private function typedCents(int $apartmentId): int
    {
        $typed = $this->amounts[$apartmentId] ?? '';

        return is_string($typed) ? (Money::parse($typed) ?? 0) : 0;
    }

    public function save(): void
    {
        $this->expense ? $this->authorize('update', $this->expense) : $this->authorize('create', Expense::class);

        if (! $this->hasUnits) {
            throw ValidationException::withMessages(['apartments' => __('Add units to this building first. Expenses are split across its units by area.')]);
        }

        $manual = $this->isManual;

        $amountRule = function (string $attribute, mixed $value, Closure $fail): void {
            $cents = is_string($value) ? Money::parse($value) : null;

            if ($cents === null || $cents <= 0) {
                $fail(__('Enter an amount like 125 or 125.50.'));
            } elseif ($cents > 100_000_000) {
                $fail(__('The amount cannot be more than $1,000,000.'));
            }
        };

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
        $names = [
            'title' => __('Title'),
            'amount' => __('Amount (USD)'),
            'expense_date' => __('Date'),
            'notes' => __('Notes'),
        ];

        if ($manual) {
            // Editing keeps the units it has; a new one needs at least one picked.
            if (! $this->expense) {
                $rules['chosen'] = ['required', 'array'];
            }
            foreach ($this->chargedIds as $id) {
                $rules["amounts.{$id}"] = ['required', $amountRule];
                $names["amounts.{$id}"] = __('Amount (USD)');
            }
        } else {
            $rules['amount'] = ['required', $amountRule];
        }

        $this->validate($rules, ['chosen.required' => __('Choose at least one unit.')], $names);

        // Only ids that are not this building's units were picked.
        if ($manual && $this->chargedIds === []) {
            throw ValidationException::withMessages(['chosen' => __('Choose at least one unit.')]);
        }

        $direct = $this->isDirect;
        $shares = $manual ? array_combine($this->chargedIds, array_map($this->typedCents(...), $this->chargedIds)) : [];
        $cents = $manual ? array_sum($shares) : Money::parse($this->amount);

        // Charged in full: the property itself is the only "share".
        if ($direct) {
            $manual = true;
            $shares = [$this->property->id => $cents];
        }

        if ($cents > 100_000_000) {
            throw ValidationException::withMessages(['chosen' => __('The amount cannot be more than $1,000,000.')]);
        }

        try {
            $expense = DB::transaction(function () use ($manual, $shares, $cents) {
                $expense = $this->expense ?? new Expense([
                    'property_id' => $this->property->id,
                    'split_mode' => $manual ? SplitMode::Manual : SplitMode::Area,
                ]);
                $expense->fill([
                    'title' => trim($this->title),
                    'amount_cents' => $cents,
                    'expense_date' => $this->expense_date,
                    'notes' => trim($this->notes) === '' ? null : trim($this->notes),
                ])->save();

                // Editing only ever touches the units originally charged.
                $manual ? $expense->chargeManually($shares) : $expense->recalculateCharges();

                // Charged once: the request keeps its expense. (Sent twice, the second one changes nothing.)
                if ($this->maintenanceRequest) {
                    $request = MaintenanceRequest::query()->lockForUpdate()->findOrFail($this->maintenanceRequest->id);
                    if (! $request->canBeCharged()) {
                        throw ValidationException::withMessages(['title' => __('The cost of this request was already charged.')]);
                    }
                    // Its cost is now what was charged, also when another amount was typed here.
                    $request->cost_cents = $expense->amount_cents;
                    $request->expense()->associate($expense)->save();
                }
                if ($this->serviceItem) {
                    $item = ServiceItem::query()->lockForUpdate()->findOrFail($this->serviceItem->id);
                    if (! $item->canBeCharged()) {
                        throw ValidationException::withMessages(['title' => __('This was already charged.')]);
                    }
                    $item->amount_cents = $expense->amount_cents;
                    $item->expense()->associate($expense)->save();
                }

                return $expense;
            });
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(match (true) {
                $direct => ['amount' => __('Enter an amount like 125 or 125.50.')],
                $manual => ['chosen' => __('Choose at least one unit.')],
                default => ['amount' => __('The amount is too small to split across the units.')],
            });
        }

        // Only a new expense notifies the clients it was charged to, not an edit; sent once its charges are saved.
        if ($expense->wasRecentlyCreated) {
            NewExpense::sendFor($expense);
        }

        match (true) {
            $this->maintenanceRequest !== null => $this->redirectRoute('admin.maintenance.show', $this->maintenanceRequest, navigate: true),
            $this->serviceItem !== null => $this->redirectRoute('admin.services.show', $this->serviceItem->service_id, navigate: true),
            default => $this->redirectRoute('admin.expenses.show', $expense, navigate: true),
        };
    }

    public function delete(): void
    {
        abort_unless($this->expense !== null, 404);
        $this->authorize('delete', $this->expense);

        Flux::modal('delete-expense')->close();

        // Its charges (and so every share in the balances) and its notifications go together, or not at all.
        DB::transaction(function (): void {
            NewExpense::forgetFor($this->expense);
            $this->expense->charges()->delete();
            $this->expense->delete();
        });

        $this->property->isBuilding()
            ? $this->redirectRoute('admin.buildings.show', $this->property, navigate: true)
            : $this->redirectRoute('admin.properties.show', $this->property, navigate: true);
    }
}; ?>

@php
    $propertyUrl = $property->isBuilding() ? route('admin.buildings.show', $property) : route('admin.properties.show', $property);
    $backUrl = match (true) {
        $expense !== null => route('admin.expenses.show', $expense),
        $maintenanceRequest !== null => route('admin.maintenance.show', $maintenanceRequest),
        $serviceItem !== null => route('admin.services.show', $serviceItem->service_id),
        default => $propertyUrl,
    };
    $parentCrumbs = [[__('Properties'), route('admin.home')], ...($property->building ? [[$property->building->name, route('admin.buildings.show', $property->building)]] : []), [$property->isUnit() ? $property->label() : $property->name, $propertyUrl]];
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$backUrl"
               :label="$maintenanceRequest ? __('Maintenance') : ($serviceItem ? $serviceItem->service->displayTitle() : ($property->isUnit() ? $property->label() : $property->name))"
               :crumbs="match (true) {
                   $expense !== null => [...$parentCrumbs, [$expense->displayTitle(), $backUrl], [__('Edit expense'), null]],
                   $maintenanceRequest !== null => [[__('Maintenance'), route('admin.maintenance.index')], [$maintenanceRequest->category->label().' · '.MaintenanceRequest::placeLabel($property), $backUrl], [__('Charge the cost'), null]],
                   $serviceItem !== null => [[__('Services'), route('admin.services.index')], [$serviceItem->service->displayTitle(), $backUrl], [__('Charge the cost'), null]],
                   default => [...$parentCrumbs, [__('Add expense'), null]],
               }" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$expense ? __('Edit expense') : ($maintenanceRequest || $serviceItem ? __('Charge the cost') : __('Add expense'))" />

        @if ($maintenanceRequest)
            <div class="flex items-center justify-between gap-4 rounded-[20px] bg-gold-tint p-4" data-test="maintenance-cost">
                <p class="min-w-0 text-[14px] text-fg-2"><bdi>{{ MaintenanceRequest::placeLabel($property) }}</bdi></p>
                <p class="shrink-0 text-[14px] font-semibold">{{ __('Cost') }}: <bdi dir="ltr" class="font-latin font-bold">{{ Money::format($maintenanceRequest->cost_cents) }}</bdi></p>
            </div>
        @endif

        @if ($serviceItem)
            <div class="flex items-center justify-between gap-4 rounded-[20px] bg-gold-tint p-4" data-test="service-cost">
                <p class="min-w-0 text-[14px] text-fg-2"><x-place :property="$property" common /></p>
                <p class="shrink-0 text-[14px] font-semibold">{{ __('Cost') }}: <bdi dir="ltr" class="font-latin font-bold">{{ Money::format($serviceItem->amount_cents) }}</bdi></p>
            </div>
        @endif

        @if (! $this->hasUnits)
            <x-notice :heading="__('This building has no units yet.')">
                {{ __('Add units to this building first. Expenses are split across its units by area.') }}
            </x-notice>

            <div class="flex items-center gap-2">
                <x-button icon="plus" class="flex-1" :href="route('admin.units.create', $property)">{{ __('Add unit') }}</x-button>
                <x-button variant="link" :href="$backUrl">{{ __('Cancel') }}</x-button>
            </div>
        @else
            <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
                <flux:input wire:model="title" :label="__('Title')" :placeholder="__('e.g. Generator diesel')" required />

                @unless ($expense || $this->isDirect)
                    <fieldset>
                        <legend class="mb-2 text-sm font-medium text-fg">{{ __('Split') }}</legend>
                        <div class="grid grid-cols-2 gap-0.5 rounded-[14px] bg-segment p-1">
                            @foreach (SplitMode::cases() as $mode)
                                <label class="flex h-11 cursor-pointer items-center justify-center rounded-[11px] text-[14px] font-semibold text-muted transition-colors has-checked:bg-ink has-checked:font-bold has-checked:text-gold has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-fg">
                                    <input type="radio" wire:model.live="split_mode" name="split_mode" value="{{ $mode->value }}" class="sr-only">
                                    {{ $mode->label() }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endunless

                <p class="flex gap-2 text-[13.5px] leading-relaxed text-muted">
                    <x-icon name="receipt" :size="16" class="mt-0.5" />
                    @if ($this->isDirect)
                        {{ __('The whole amount is charged to :property.', ['property' => $property->fullLabel()]) }}
                    @elseif (! $this->isManual)
                        {{ __('The amount is split across the building’s units by area.') }}
                    @elseif ($expense)
                        {{ __('Split manually. You can change the amounts of the units originally charged.') }}
                    @else
                        {{ __('Pick the units and type the exact amount for each. The total is their sum.') }}
                    @endif
                </p>

                <div @class(['grid gap-3', 'grid-cols-2' => ! $this->isManual])>
                    @unless ($this->isManual)
                        <flux:input wire:model="amount" wire:key="amount" :label="__('Amount (USD)')" inputmode="decimal" required dir="ltr" placeholder="0.00" />
                    @endunless
                    <flux:input wire:model="expense_date" wire:key="date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />
                </div>

                @if ($this->isManual)
                    <fieldset class="flex flex-col" data-test="manual-split">
                        <legend class="mb-1 text-sm font-medium text-fg">{{ __('Units') }}</legend>

                        <ul class="divide-y divide-line">
                            @foreach ($this->manualApartments as $apt)
                                @php($charged = in_array($apt->id, $this->chargedIds, true))
                                <li wire:key="manual-{{ $apt->id }}" class="py-1.5">
                                    <div class="flex min-h-14 items-center gap-3">
                                        <label @class(['flex min-h-12 min-w-0 flex-1 items-center gap-3', 'cursor-pointer' => ! $expense])>
                                            @unless ($expense)
                                                <input type="checkbox" wire:model.live="chosen" value="{{ $apt->id }}" class="size-6 shrink-0 accent-gold">
                                            @endunless
                                            <span class="min-w-0">
                                                <span class="block truncate text-[14.5px] font-bold"><bdi>{{ $apt->label() }}</bdi></span>
                                                <span class="mt-0.5 block truncate text-[12.5px] text-muted"><bdi>{{ $apt->owner?->name ?? __('No client') }}</bdi></span>
                                            </span>
                                        </label>
                                        @if ($charged)
                                            <div class="w-28 shrink-0">
                                                <flux:input wire:model.live.debounce.400ms="amounts.{{ $apt->id }}" inputmode="decimal" required dir="ltr" placeholder="0.00"
                                                            :aria-label="__('Amount for :property', ['property' => $apt->label()])" />
                                            </div>
                                        @endif
                                    </div>
                                    <flux:error name="amounts.{{ $apt->id }}" />
                                </li>
                            @endforeach
                        </ul>

                        <div class="mt-1 flex items-center justify-between gap-3 border-t border-line pt-3.5">
                            <p class="text-[15px] font-bold">{{ __('Total') }}</p>
                            <p class="font-latin text-[20px] font-extrabold" data-test="manual-total" aria-live="polite"><bdi dir="ltr">{{ Money::format($this->manualTotalCents) }}</bdi></p>
                        </div>
                        <flux:error name="chosen" />
                    </fieldset>
                @endif

                <flux:textarea wire:model="notes" :label="__('Notes')" rows="3" />

                <div class="flex items-center gap-2 pt-1">
                    <x-button type="submit" variant="gold" class="flex-1">{{ __('Save') }}</x-button>
                    <x-button variant="link" :href="$backUrl">{{ __('Cancel') }}</x-button>
                </div>
            </form>
        @endif

        @if ($expense)
            <x-delete-action name="delete-expense" :label="__('Delete expense')" :heading="__('Delete this expense?')"
                             :text="__('Its shares are removed from the balances. This cannot be undone.')" />
        @endif
    </div>
</div>
