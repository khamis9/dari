<?php

use App\Models\Announcement;
use App\Models\Building;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Announcement')] class extends Component {
    public Building $building;
    public ?Announcement $announcement = null;

    public string $title = '';
    public string $body = '';
    public string $announcement_date = '';

    public function mount(?Building $building = null, ?Announcement $announcement = null): void
    {
        if ($announcement?->exists) {
            $this->announcement = $announcement;
            $this->building = $announcement->building;
            $this->title = $announcement->title;
            $this->body = $announcement->body;
            $this->announcement_date = $announcement->announcement_date->toDateString();
        } else {
            $this->building = $building;
            // "Today" is the manager's day in Beirut, not UTC's.
            $this->announcement_date = now('Asia/Beirut')->toDateString();
        }
    }

    public function save(): void
    {
        $this->title = trim($this->title);
        $this->body = trim($this->body);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
            'announcement_date' => ['required', 'date_format:Y-m-d'],
        ], [], [
            'title' => __('Title'),
            'body' => __('Message'),
            'announcement_date' => __('Date'),
        ]);

        $announcement = $this->announcement ?? new Announcement(['building_id' => $this->building->id]);
        $announcement->fill($validated)->save();

        $this->redirectRoute('admin.buildings.show', $this->building, navigate: true);
    }

    public function delete(): void
    {
        Flux::modal('delete-announcement')->close();

        $this->announcement->delete();

        $this->redirectRoute('admin.buildings.show', $this->building, navigate: true);
    }
}; ?>

<section class="mx-auto w-full max-w-xl space-y-6">
    <div class="space-y-1">
        <flux:heading size="xl" level="1" class="font-heading text-[1.75rem]! leading-tight font-semibold sm:text-[2rem]!">
            {{ $announcement ? __('Edit announcement') : __('Add announcement') }}
        </flux:heading>
        <flux:text class="wrap-anywhere"><bdi>{{ $building->name }}</bdi></flux:text>
    </div>

    <form wire:submit="save" class="surface-card space-y-5 p-5 sm:p-6">
        <flux:input wire:model="title" :label="__('Title')" required dir="auto" />

        <flux:textarea wire:model="body" :label="__('Message')" rows="6" required dir="auto" />

        <flux:input wire:model="announcement_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />

        <div class="flex gap-3 pt-1">
            <flux:button type="submit" variant="primary" class="flex-1">{{ __('Save') }}</flux:button>
            <flux:button :href="route('admin.buildings.show', $building)" wire:navigate>{{ __('Cancel') }}</flux:button>
        </div>
    </form>

    @if ($announcement)
        <div class="pt-2">
            <flux:modal.trigger name="delete-announcement">
                <flux:button variant="ghost" icon="trash" class="w-full text-danger! hover:bg-danger-soft!">{{ __('Delete announcement') }}</flux:button>
            </flux:modal.trigger>
        </div>

        <flux:modal name="delete-announcement" class="w-[calc(100vw-2rem)] max-w-sm">
            <div class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg" class="font-heading text-xl! font-semibold">{{ __('Delete this announcement?') }}</flux:heading>
                    <flux:text>{{ __('Owners will no longer see it. This cannot be undone.') }}</flux:text>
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
