<?php

use App\Enums\PettyCashStatus;
use App\Livewire\Concerns\PicksDocuments;
use App\Models\Attachment;
use App\Models\PettyCashEntry;
use App\Models\User;
use App\Notifications\Admin\PettyCashAwaitingApproval;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Petty cash: cash given to an admin, or something the logged-in admin paid for with it (with its receipt). A
| spending then waits for approval; changed by its holder, it waits again.
*/
new #[Title('Petty cash')] class extends Component {
    use PicksDocuments;

    #[Locked]
    public ?PettyCashEntry $entry = null;

    /** given or spent */
    #[Locked]
    public string $kind = PettyCashEntry::SPENT;

    public string $holder_id = '';
    public string $amount = '';
    public string $entry_date = '';
    public string $description = '';

    /** Receipts already saved that go once the form is saved. */
    #[Locked]
    public array $removed = [];

    public function mount(?string $kind = null, ?PettyCashEntry $entry = null): void
    {
        if ($entry?->exists) {
            $this->authorize('update', $entry);

            $this->entry = $entry;
            $this->kind = $entry->kind;
            $this->holder_id = (string) $entry->holder_id;
            $this->amount = Money::toInput($entry->amount_cents);
            $this->entry_date = $entry->entry_date->toDateString();
            $this->description = (string) $entry->description;

            return;
        }

        $this->authorize('create', PettyCashEntry::class);

        $this->kind = $kind === PettyCashEntry::GIVEN ? PettyCashEntry::GIVEN : PettyCashEntry::SPENT;
        // The manager works in Beirut: "today" is his day, not UTC's.
        $this->entry_date = now('Asia/Beirut')->toDateString();
    }

    #[Computed]
    public function admins()
    {
        return User::query()->where('role', 'admin')->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function receipts()
    {
        return $this->entry === null ? collect() : $this->entry->attachments()->whereNotIn('id', $this->removed)->get();
    }

    protected function savedDocumentCount(): int
    {
        return $this->receipts->count();
    }

    /** Goes with Save: until then nothing is lost. */
    public function removeAttachment(int $id): void
    {
        if ($this->receipts->contains('id', $id)) {
            $this->removed[] = $id;
            unset($this->receipts);
        }
    }

    public function save(): void
    {
        $this->entry ? $this->authorize('update', $this->entry) : $this->authorize('create', PettyCashEntry::class);

        $spending = $this->kind === PettyCashEntry::SPENT;
        $this->description = trim($this->description);

        $this->validate([
            'holder_id' => $spending ? [] : ['required', Rule::exists('users', 'id')->where('role', 'admin')],
            'amount' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                $cents = Money::parse((string) $value);

                if ($cents === null || $cents <= 0) {
                    $fail(__('Enter an amount like 125 or 125.50.'));
                } elseif ($cents > 100_000_000) {
                    $fail(__('The amount cannot be more than $1,000,000.'));
                }
            }],
            'entry_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Beirut')->toDateString()],
            'description' => [Rule::requiredIf($spending), 'string', 'max:255'],
            ...($spending ? $this->documentRules() : []),
        ], [
            'holder_id.required' => __('Choose an admin.'),
            'entry_date.before_or_equal' => __('The date cannot be in the future.'),
            'description.required' => __('Type what it was spent on.'),
        ], [
            'holder_id' => __('Given to'),
            'amount' => __('Amount (USD)'),
            'entry_date' => __('Date'),
            'description' => $spending ? __('What for') : __('Notes'),
        ]);

        if ($spending && $this->savedDocumentCount() + count($this->documents) === 0) {
            throw ValidationException::withMessages(['documents' => __('Add a photo or PDF of the receipt.')]);
        }

        $entry = DB::transaction(function () use ($spending): PettyCashEntry {
            if ($this->entry) {
                $entry = PettyCashEntry::query()->lockForUpdate()->findOrFail($this->entry->id);
                // Approved by another admin meanwhile: it is fixed.
                $this->authorize('update', $entry);
            } else {
                $entry = new PettyCashEntry(['kind' => $this->kind, 'recorded_by_id' => Auth::id()]);
            }

            $entry->fill([
                // A spending is always the logged-in admin's own.
                'holder_id' => $spending ? Auth::id() : (int) $this->holder_id,
                'amount_cents' => Money::parse($this->amount),
                'entry_date' => $this->entry_date,
                'description' => $this->description === '' ? null : $this->description,
            ]);
            if ($spending) {
                $entry->resetDecision();
            }
            $entry->save();

            if ($spending) {
                $gone = $entry->attachments()->whereIn('id', $this->removed)->get();
                $gone->each->delete();
                DB::afterCommit(fn () => Storage::disk(Attachment::DISK)->delete($gone->pluck('path')->all()));

                $entry->attachFiles($this->documents);
            }

            return $entry;
        });

        if ($spending) {
            PettyCashAwaitingApproval::sendFor($entry);
        }

        $spending
            ? $this->redirectRoute('admin.petty-cash.show', $entry, navigate: true)
            : $this->redirectRoute('admin.petty-cash.holder', $entry->holder_id, navigate: true);
    }

    public function delete(): void
    {
        abort_unless($this->entry !== null, 404);

        Flux::modal('delete-entry')->close();

        $holder = $this->entry->holder_id;

        DB::transaction(function (): void {
            $entry = PettyCashEntry::query()->lockForUpdate()->findOrFail($this->entry->id);
            $this->authorize('delete', $entry);
            $entry->delete();
        });

        $this->redirectRoute('admin.petty-cash.holder', $holder, navigate: true);
    }
}; ?>

@php
    $spending = $kind === PettyCashEntry::SPENT;
    $heading = match (true) {
        $spending => $entry ? __('Edit spending') : __('Record spending'),
        default => $entry ? __('Edit cash given') : __('Give cash'),
    };
    $back = match (true) {
        $entry === null => route('admin.petty-cash.index'),
        $spending => route('admin.petty-cash.show', $entry),
        default => route('admin.petty-cash.holder', $entry->holder_id),
    };
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="__('Petty cash')"
               :crumbs="[[__('Services'), route('admin.services.index')], [__('Petty cash'), route('admin.petty-cash.index')], [$heading, null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$heading"
                       :description="$spending ? __('It counts in your balance once an admin approves it.') : __('It is added to the admin’s petty cash balance.')" />

        @if ($entry?->status === PettyCashStatus::Rejected)
            <x-notice :heading="__('Rejected')">{{ $entry->rejection_reason }}</x-notice>
        @endif

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline" data-test="petty-cash-form">
            @unless ($spending)
                <flux:select wire:model="holder_id" :label="__('Given to')" data-test="holder-field">
                    <flux:select.option value="">{{ __('Choose an admin') }}</flux:select.option>
                    @foreach ($this->admins as $admin)
                        <flux:select.option value="{{ $admin->id }}">{{ $admin->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endunless

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="amount" :label="__('Amount (USD)')" inputmode="decimal" required dir="ltr" placeholder="0.00" data-test="amount" />
                <flux:input wire:model="entry_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" data-test="entry-date" />
            </div>

            <flux:input wire:model="description" :label="$spending ? __('What for') : __('Notes')" :required="$spending" maxlength="255"
                        :placeholder="$spending ? __('e.g. Light bulbs for the entrance') : ''" data-test="description" />

            @if ($spending)
                <div class="flex flex-col gap-2.5">
                    <div>
                        <p class="text-sm font-medium text-fg">{{ __('Receipt (petty cash)') }}</p>
                        <p class="mt-1 text-[13px] leading-relaxed text-muted">{{ __('A photo or PDF of the receipt, :mb MB each at most.', ['mb' => Attachment::MAX_KB / 1024]) }}</p>
                    </div>
                    @if ($this->receipts->isNotEmpty())
                        <x-attachment-list :attachments="$this->receipts" removable />
                    @endif
                    <x-document-field :documents="$documents" :full="$this->receipts->count() + count($documents) >= Attachment::MAX_FILES" />
                </div>
            @endif

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" variant="gold" class="flex-1" wire:loading.attr="disabled" wire:target="save, pickedDocuments" data-test="save">{{ $spending ? __('Send for approval') : __('Save') }}</x-button>
                <x-button variant="link" :href="$back">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($entry)
            <x-delete-action name="delete-entry" :label="__('Delete')" :heading="$spending ? __('Delete this spending?') : __('Delete this cash given?')"
                             :text="$spending ? __('Its receipt is deleted too. This cannot be undone.') : __('It is removed from the admin’s balance. This cannot be undone.')" />
        @endif
    </div>
</div>
