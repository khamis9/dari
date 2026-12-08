<?php

use App\Models\Announcement;
use App\Models\Building;
use App\Notifications\NewAnnouncement;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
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
        $announcement?->exists ? $this->authorize('update', $announcement) : $this->authorize('create', Announcement::class);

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
        $this->announcement ? $this->authorize('update', $this->announcement) : $this->authorize('create', Announcement::class);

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

        // Only a new announcement notifies the building's owners, not an edit.
        if ($announcement->wasRecentlyCreated) {
            NewAnnouncement::sendFor($announcement);
        }

        $this->redirectRoute('admin.buildings.show', ['building' => $this->building, 'tab' => 'announcements'], navigate: true);
    }

    public function delete(): void
    {
        abort_unless($this->announcement !== null, 404);
        $this->authorize('delete', $this->announcement);

        Flux::modal('delete-announcement')->close();

        // Its notifications go too: they would open a page that no longer exists.
        DB::transaction(function (): void {
            NewAnnouncement::forgetFor($this->announcement);
            $this->announcement->delete();
        });

        // Back to the Notices tab it was opened from.
        $this->redirectRoute('admin.buildings.show', ['building' => $this->building, 'tab' => 'announcements'], navigate: true);
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.buildings.show', ['building' => $building, 'tab' => 'announcements'])" :label="$building->name" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$announcement ? __('Edit announcement') : __('Add announcement')" />

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <flux:input wire:model="title" :label="__('Title')" required />

            <flux:textarea wire:model="body" :label="__('Message')" rows="6" required />

            <flux:input wire:model="announcement_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" class="flex-1">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="route('admin.buildings.show', ['building' => $building, 'tab' => 'announcements'])">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($announcement)
            <x-delete-action name="delete-announcement" :label="__('Delete announcement')" :heading="__('Delete this announcement?')"
                             :text="__('Owners will no longer see it. This cannot be undone.')" />
        @endif
    </div>
</div>
