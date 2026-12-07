<?php

use App\Models\Building;
use App\Models\Expense;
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

                // Editing deletes and recreates the charges from the apartments as they are now.
                $expense->recalculateCharges();

                return $expense;
            });
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['amount' => __('The amount is too small to split across the apartments.')]);
        }

        $this->redirectRoute('admin.expenses.show', $expense, navigate: true);
    }

    public function delete(): void
    {
        Flux::modal('delete-expense')->close();

        DB::transaction(function (): void {
            $this->expense->charges()->delete();
            $this->expense->delete();
        });

        $this->redirectRoute('admin.buildings.show', $this->building, navigate: true);
    }
}; ?>

<section class="mx-auto w-full max-w-xl space-y-6">
    <div class="space-y-1">
        <flux:heading size="xl" level="1" class="font-heading text-[1.75rem]! leading-tight font-semibold sm:text-[2rem]!">
            {{ $expense ? __('Edit expense') : __('Add expense') }}
        </flux:heading>
        <flux:text class="wrap-anywhere"><bdi>{{ $building->name }}</bdi></flux:text>
    </div>

    @if (! $this->hasApartments)
        <flux:callout variant="warning" icon="exclamation-triangle" :heading="__('This building has no apartments yet.')">
            <flux:callout.text>{{ __('Add apartments to this building first. Expenses are split across its apartments by area.') }}</flux:callout.text>
        </flux:callout>

        <div class="flex gap-3">
            <flux:button variant="primary" icon="plus" class="flex-1" :href="route('admin.apartments.create', $building)" wire:navigate>
                {{ __('Add apartment') }}
            </flux:button>
            <flux:button :href="route('admin.buildings.show', $building)" wire:navigate>{{ __('Cancel') }}</flux:button>
        </div>
    @else
        <form wire:submit="save" class="surface-card space-y-5 p-5 sm:p-6">
            <flux:input wire:model="title" :label="__('Title')" :placeholder="__('e.g. Generator diesel')" required dir="auto" />

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="amount" :label="__('Amount (USD)')" inputmode="decimal" required dir="ltr" placeholder="0.00" />
                <flux:input wire:model="expense_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />
            </div>

            <flux:textarea wire:model="notes" :label="__('Notes')" rows="3" dir="auto" />

            <flux:text size="sm">{{ __('The amount is split across the building’s apartments by area.') }}</flux:text>

            <div class="flex gap-3 pt-1">
                <flux:button type="submit" variant="primary" class="flex-1">{{ __('Save') }}</flux:button>
                <flux:button :href="$expense ? route('admin.expenses.show', $expense) : route('admin.buildings.show', $building)" wire:navigate>{{ __('Cancel') }}</flux:button>
            </div>
        </form>
    @endif

    @if ($expense)
        <div class="pt-2">
            <flux:modal.trigger name="delete-expense">
                <flux:button variant="ghost" icon="trash" class="w-full text-danger! hover:bg-danger-soft!">{{ __('Delete expense') }}</flux:button>
            </flux:modal.trigger>
        </div>

        <flux:modal name="delete-expense" class="w-[calc(100vw-2rem)] max-w-sm">
            <div class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg" class="font-heading text-xl! font-semibold">{{ __('Delete this expense?') }}</flux:heading>
                    <flux:text>{{ __('Its shares are removed from every apartment’s balance. This cannot be undone.') }}</flux:text>
                </div>
                <div class="flex gap-3">
                    <flux:modal.close>
                        <flux:button>{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="delete" class="flex-1">{{ __('Delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</section>
