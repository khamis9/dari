<?php

use App\Models\Announcement;
use App\Models\AnnouncementPhoto;
use App\Models\Property;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use Flux\Flux;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Announcement')] class extends Component {
    use WithFileUploads;

    /** Set for a building announcement; $client is set for a personal one. */
    public ?Property $building = null;
    public ?User $client = null;
    public ?Announcement $announcement = null;

    public string $title = '';
    public string $body = '';
    public string $announcement_date = '';

    /** What the file inputs just picked, per kind; checked, then moved to $uploads. */
    public array $picked = ['gallery' => [], 'before' => [], 'after' => []];

    /** New photos waiting for Save, per kind. */
    public array $uploads = ['gallery' => [], 'before' => [], 'after' => []];

    /** Ids of saved photos to delete on Save. */
    public array $removed = [];

    public function mount(?Property $building = null, ?User $client = null, ?Announcement $announcement = null): void
    {
        $announcement?->exists ? $this->authorize('update', $announcement) : $this->authorize('create', Announcement::class);

        if ($announcement?->exists) {
            $this->announcement = $announcement;
            $this->building = $announcement->property;
            $this->client = $announcement->client;
            $this->title = $announcement->title;
            $this->body = $announcement->body;
            $this->announcement_date = $announcement->announcement_date->toDateString();
        } else {
            if ($client?->exists) {
                // Only client accounts (404 for an admin's id).
                $this->authorize('update', $client);
                $this->client = $client;
            } else {
                abort_unless($building?->exists === true && $building->isBuilding(), 404);
                $this->building = $building;
            }

            // "Today" is the manager's day in Beirut, not UTC's.
            $this->announcement_date = now('Asia/Beirut')->toDateString();
        }
    }

    /** Saved photos that are staying. */
    #[Computed]
    public function savedPhotos()
    {
        return $this->announcement
            ? $this->announcement->photos()->whereNotIn('id', $this->removed)->get()
            : collect();
    }

    public function photoCount(): int
    {
        return $this->savedPhotos->count() + count(Arr::flatten(Arr::only($this->uploads, AnnouncementPhoto::KINDS)));
    }

    public function updatedPicked(): void
    {
        foreach (AnnouncementPhoto::KINDS as $kind) {
            $files = Arr::wrap($this->picked[$kind] ?? []);

            if ($files === []) {
                continue;
            }

            $this->resetErrorBag("picked.{$kind}");

            foreach ($files as $file) {
                if ($this->photoCount() >= Announcement::MAX_PHOTOS) {
                    $this->addError("picked.{$kind}", __('At most :max photos per announcement.', ['max' => Announcement::MAX_PHOTOS]));
                    break;
                }

                $check = Validator::make(['photo' => $file], ['photo' => AnnouncementPhoto::rules()], Property::photoMessages(), ['photo' => __('Photo')]);

                if ($check->fails()) {
                    $this->addError("picked.{$kind}", $check->errors()->first('photo'));

                    continue;
                }

                $this->uploads[$kind][] = $file;
            }

            $this->picked[$kind] = [];
        }
    }

    public function discardUpload(string $kind, int $index): void
    {
        if (isset($this->uploads[$kind][$index])) {
            array_splice($this->uploads[$kind], $index, 1);
            $this->resetErrorBag();
        }
    }

    public function removePhoto(int $id): void
    {
        $this->removed[] = $id;
        unset($this->savedPhotos);
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->announcement ? $this->authorize('update', $this->announcement) : $this->authorize('create', Announcement::class);

        $this->title = trim($this->title);
        $this->body = trim($this->body);

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
            'announcement_date' => ['required', 'date_format:Y-m-d'],
        ];
        $names = ['title' => __('Title'), 'body' => __('Message'), 'announcement_date' => __('Date')];

        foreach (AnnouncementPhoto::KINDS as $kind) {
            $rules["uploads.{$kind}.*"] = AnnouncementPhoto::rules();
            $names["uploads.{$kind}.*"] = __('Photo');
        }

        $messages = array_merge(...array_map(fn (string $kind) => Property::photoMessages("uploads.{$kind}.*"), AnnouncementPhoto::KINDS));

        $validated = Arr::only($this->validate($rules, $messages, $names), ['title', 'body', 'announcement_date']);

        if ($this->photoCount() > Announcement::MAX_PHOTOS) {
            $this->addError('picked.gallery', __('At most :max photos per announcement.', ['max' => Announcement::MAX_PHOTOS]));

            return;
        }

        $announcement = $this->announcement ?? new Announcement(['property_id' => $this->building?->id, 'client_id' => $this->client?->id]);
        $isNew = ! $announcement->exists;

        DB::transaction(function () use ($announcement, $validated): void {
            $announcement->fill($validated)->save();
            $this->savePhotos($announcement);
        });

        // Only a new announcement notifies, not an edit. Sent after the photos: the push shows the first.
        if ($isNew) {
            NewAnnouncement::sendFor($announcement);
        }

        $this->redirect($this->backUrl(), navigate: true);
    }

    private function savePhotos(Announcement $announcement): void
    {
        $disk = Storage::disk(AnnouncementPhoto::DISK);

        $gone = $announcement->photos()->whereIn('id', $this->removed)->get();
        $gone->each->delete();
        DB::afterCommit(fn () => $disk->delete($gone->pluck('path')->all()));

        $position = (int) $announcement->photos()->max('position');

        foreach (AnnouncementPhoto::KINDS as $kind) {
            foreach ($this->uploads[$kind] ?? [] as $file) {
                // store() names the file with a random hash and the extension of its real (sniffed) type.
                $path = $file->store('announcements', AnnouncementPhoto::DISK);
                $announcement->photos()->create(['kind' => $kind, 'path' => $path, 'position' => ++$position]);
            }
        }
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

        $this->redirect($this->backUrl(), navigate: true);
    }

    /** Where it was opened from: the client's page, or the building's Notices tab. */
    public function backUrl(): string
    {
        return $this->client
            ? route('admin.clients.show', $this->client)
            : route('admin.buildings.show', ['building' => $this->building, 'tab' => 'announcements']);
    }
}; ?>

@php($full = $this->photoCount() >= \App\Models\Announcement::MAX_PHOTOS)

<div class="leading-[normal]">
    <x-top-bar :back="$this->backUrl()" :label="$client ? $client->name : $building->name"
               :crumbs="[
                   ...($client
                       ? [[__('Clients'), route('admin.clients.index')], [$client->name, $this->backUrl()]]
                       : [[__('Properties'), route('admin.home')], [$building->name, $this->backUrl()]]),
                   [$announcement ? __('Edit announcement') : __('Add announcement'), null],
               ]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$announcement ? __('Edit announcement') : __('Add announcement')"
                       :description="$client ? __('Personal: only :name sees it.', ['name' => $client->name]) : null" />

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <flux:input wire:model="title" :label="__('Title')" required />

            <flux:textarea wire:model="body" :label="__('Message')" rows="6" required />

            <flux:input wire:model="announcement_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />

            <div class="flex flex-col gap-4 border-t border-line pt-5">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="text-[16px] font-bold">{{ __('Photos') }}</h2>
                    <p class="text-[13px] text-muted" data-test="photo-count">{{ __(':count of :max', ['count' => $this->photoCount(), 'max' => \App\Models\Announcement::MAX_PHOTOS]) }}</p>
                </div>

                <x-photo-field kind="gallery" :label="__('Gallery')" :saved="$this->savedPhotos->where('kind', 'gallery')" :uploads="$uploads['gallery']" :full="$full" />
            </div>

            <div class="flex flex-col gap-4 border-t border-line pt-5">
                <div>
                    <h2 class="text-[16px] font-bold">{{ __('Before and after') }}</h2>
                    <p class="mt-1 text-[13px] leading-relaxed text-muted">{{ __('Optional, for work that was fixed. The first "before" photo is compared with the first "after" photo, and so on.') }}</p>
                </div>

                <x-photo-field kind="before" :label="__('Before')" :saved="$this->savedPhotos->where('kind', 'before')" :uploads="$uploads['before']" :full="$full" />
                <x-photo-field kind="after" :label="__('After')" :saved="$this->savedPhotos->where('kind', 'after')" :uploads="$uploads['after']" :full="$full" />
            </div>

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" class="flex-1" wire:loading.attr="disabled" wire:target="picked.gallery, picked.before, picked.after">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="$this->backUrl()">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($announcement)
            <x-delete-action name="delete-announcement" :label="__('Delete announcement')" :heading="__('Delete this announcement?')"
                             :text="$client ? __('The client will no longer see it. This cannot be undone.') : __('Clients and building contacts will no longer see it. This cannot be undone.')" />
        @endif
    </div>
</div>
