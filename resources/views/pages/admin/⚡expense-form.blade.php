<?php

use App\Enums\SplitMode;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\Expense;
use App\Notifications\NewExpense;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Expense')] class extends Component {
    public Building $building;
    public ?Expense $expense = null;

    public string $title = '';
    public string $split_mode = 'area';
    /** By area: the total to split. */
    public string $amount = '';
    /** Manual: ids of the picked apartments, and the amount typed for each (by apartment id). */
    public array $chosen = [];
    public array $amounts = [];
    public string $expense_date = '';
    public string $notes = '';

    public function mount(?Building $building = null, ?Expense $expense = null): void
    {
        $expense?->exists ? $this->authorize('update', $expense) : $this->authorize('create', Expense::class);

        if ($expense?->exists) {
            $this->expense = $expense;
            $this->building = $expense->building;
            $this->title = $expense->title;
            $this->split_mode = $expense->split_mode->value;
            $this->amount = Money::toInput($expense->amount_cents);
            if ($expense->isManual()) {
                $this->amounts = $expense->charges()->pluck('amount_cents', 'apartment_id')->map(Money::toInput(...))->all();
            }
            $this->expense_date = $expense->expense_date->toDateString();
            $this->notes = (string) $expense->notes;
        } else {
            $this->building = $building;
            // The manager works in Beirut: "today" is his day, not UTC's.
            $this->expense_date = now('Asia/Beirut')->toDateString();
        }
    }

    #[Computed]
    public function hasApartments(): bool
    {
        return $this->building->apartments()->exists();
    }

    /** The split mode is chosen when the expense is added, then fixed. */
    #[Computed]
    public function isManual(): bool
    {
        return $this->expense ? $this->expense->isManual() : $this->split_mode === SplitMode::Manual->value;
    }

    /** Manual split: the apartments to pick from. When editing, only those originally charged. */
    #[Computed]
    public function manualApartments()
    {
        $query = $this->expense
            ? Apartment::whereIn('id', $this->expense->charges()->select('apartment_id'))
            : $this->building->apartments();

        return $query->with('owner:id,name')->get()
            ->sortBy([fn (Apartment $a, Apartment $b) => [$a->floor, $a->number] <=> [$b->floor, $b->number]])
            ->values();
    }

    /**
     * Manual split: the apartments that will be charged (when editing, all those originally charged).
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

        if (! $this->hasApartments) {
            throw ValidationException::withMessages(['apartments' => __('Add apartments to this building first. Expenses are split across its apartments by area.')]);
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
            // Editing keeps the apartments it has; a new one needs at least one picked.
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

        $this->validate($rules, ['chosen.required' => __('Choose at least one apartment.')], $names);

        // Only ids that are not this building's apartments were picked.
        if ($manual && $this->chargedIds === []) {
            throw ValidationException::withMessages(['chosen' => __('Choose at least one apartment.')]);
        }

        $shares = $manual ? array_combine($this->chargedIds, array_map($this->typedCents(...), $this->chargedIds)) : [];
        $cents = $manual ? array_sum($shares) : Money::parse($this->amount);

        if ($cents > 100_000_000) {
            throw ValidationException::withMessages(['chosen' => __('The amount cannot be more than $1,000,000.')]);
        }

        try {
            $expense = DB::transaction(function () use ($manual, $shares, $cents) {
                $expense = $this->expense ?? new Expense([
                    'building_id' => $this->building->id,
                    'split_mode' => $manual ? SplitMode::Manual : SplitMode::Area,
                ]);
                $expense->fill([
                    'title' => trim($this->title),
                    'amount_cents' => $cents,
                    'expense_date' => $this->expense_date,
                    'notes' => trim($this->notes) === '' ? null : trim($this->notes),
                ])->save();

                // Editing only ever touches the apartments originally charged.
                $manual ? $expense->chargeManually($shares) : $expense->recalculateCharges();

                return $expense;
            });
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages($manual
                ? ['chosen' => __('Choose at least one apartment.')]
                : ['amount' => __('The amount is too small to split across the apartments.')]);
        }

        // Only a new expense notifies the owners it was charged to, not an edit; sent once its charges are saved.
        if ($expense->wasRecentlyCreated) {
            NewExpense::sendFor($expense);
        }

        $this->redirectRoute('admin.expenses.show', $expense, navigate: true);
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

        $this->redirectRoute('admin.buildings.show', $this->building, navigate: true);
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="$expense ? route('admin.expenses.show', $expense) : route('admin.buildings.show', $building)"
               :label="$building->name"
               :crumbs="$expense
                   ? [[__('Buildings'), route('admin.home')], [$building->name, route('admin.buildings.show', $building)], [$expense->title, route('admin.expenses.show', $expense)], [__('Edit expense'), null]]
                   : [[__('Buildings'), route('admin.home')], [$building->name, route('admin.buildings.show', $building)], [__('Add expense'), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$expense ? __('Edit expense') : __('Add expense')" />

        @if (! $this->hasApartments)
            <x-notice :heading="__('This building has no apartments yet.')">
                {{ __('Add apartments to this building first. Expenses are split across its apartments by area.') }}
            </x-notice>

            <div class="flex items-center gap-2">
                <x-button icon="plus" class="flex-1" :href="route('admin.apartments.create', $building)">{{ __('Add apartment') }}</x-button>
                <x-button variant="link" :href="route('admin.buildings.show', $building)">{{ __('Cancel') }}</x-button>
            </div>
        @else
            <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
                <flux:input wire:model="title" :label="__('Title')" :placeholder="__('e.g. Generator diesel')" required />

                @unless ($expense)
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
                    @if (! $this->isManual)
                        {{ __('The amount is split across the building’s apartments by area.') }}
                    @elseif ($expense)
                        {{ __('Split manually. You can change the amounts of the apartments originally charged.') }}
                    @else
                        {{ __('Pick the apartments and type the exact amount for each. The total is their sum.') }}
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
                        <legend class="mb-1 text-sm font-medium text-fg">{{ __('Apartments') }}</legend>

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
                                                <span class="block truncate text-[14.5px] font-bold">{{ __('Apartment') }} <bdi>{{ $apt->number }}</bdi></span>
                                                <span class="mt-0.5 block truncate text-[12.5px] text-muted"><bdi>{{ $apt->owner?->name ?? __('No owner') }}</bdi></span>
                                            </span>
                                        </label>
                                        @if ($charged)
                                            <div class="w-28 shrink-0">
                                                <flux:input wire:model.live.debounce.400ms="amounts.{{ $apt->id }}" inputmode="decimal" required dir="ltr" placeholder="0.00"
                                                            :aria-label="__('Amount for apartment :number', ['number' => $apt->number])" />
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
                    <x-button variant="link" :href="$expense ? route('admin.expenses.show', $expense) : route('admin.buildings.show', $building)">{{ __('Cancel') }}</x-button>
                </div>
            </form>
        @endif

        @if ($expense)
            <x-delete-action name="delete-expense" :label="__('Delete expense')" :heading="__('Delete this expense?')"
                             :text="__('Its shares are removed from every apartment’s balance. This cannot be undone.')" />
        @endif
    </div>
</div>
