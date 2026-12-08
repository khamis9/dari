<?php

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
    public string $amount = '';
    public string $expense_date = '';
    public string $notes = '';

    public function mount(?Building $building = null, ?Expense $expense = null): void
    {
        $expense?->exists ? $this->authorize('update', $expense) : $this->authorize('create', Expense::class);

        if ($expense?->exists) {
            $this->expense = $expense;
            $this->building = $expense->building;
            $this->title = $expense->title;
            $this->amount = Money::toInput($expense->amount_cents);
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

    public function save(): void
    {
        $this->expense ? $this->authorize('update', $this->expense) : $this->authorize('create', Expense::class);

        if (! $this->hasApartments) {
            throw ValidationException::withMessages(['apartments' => __('Add apartments to this building first. Expenses are split across its apartments by area.')]);
        }

        $cents = Money::parse($this->amount);

        $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', function (string $attribute, mixed $value, Closure $fail) use ($cents): void {
                if ($cents === null || $cents <= 0) {
                    $fail(__('Enter an amount like 125 or 125.50.'));
                } elseif ($cents > 100_000_000) {
                    $fail(__('The amount cannot be more than $1,000,000.'));
                }
            }],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'title' => __('Title'),
            'amount' => __('Amount (USD)'),
            'expense_date' => __('Date'),
            'notes' => __('Notes'),
        ]);

        try {
            $expense = DB::transaction(function () use ($cents) {
                $expense = $this->expense ?? new Expense(['building_id' => $this->building->id]);
                $expense->fill([
                    'title' => trim($this->title),
                    'amount_cents' => $cents,
                    'expense_date' => $this->expense_date,
                    'notes' => trim($this->notes) === '' ? null : trim($this->notes),
                ])->save();

                // Editing re-splits over the apartments originally charged, using their saved areas.
                $expense->recalculateCharges();

                return $expense;
            });
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['amount' => __('The amount is too small to split across the apartments.')]);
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
               :label="$building->name" />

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

                <div class="grid grid-cols-2 gap-3">
                    <flux:input wire:model="amount" :label="__('Amount (USD)')" inputmode="decimal" required dir="ltr" placeholder="0.00" />
                    <flux:input wire:model="expense_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />
                </div>

                <flux:textarea wire:model="notes" :label="__('Notes')" rows="3" />

                <p class="flex gap-2 text-[13.5px] leading-relaxed text-muted">
                    <x-icon name="receipt" :size="16" class="mt-0.5" />
                    {{ __('The amount is split across the building’s apartments by area.') }}
                </p>

                <div class="flex items-center gap-2 pt-1">
                    <x-button type="submit" variant="yellow" class="flex-1">{{ __('Save') }}</x-button>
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
