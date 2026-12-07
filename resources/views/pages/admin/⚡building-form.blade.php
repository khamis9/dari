<?php

use App\Models\Building;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Building')] class extends Component {
    use WithFileUploads;

    public ?Building $building = null;

    public string $name = '';
    public string $address = '';
    public string $notes = '';
    public $photo = null;

    public function mount(?Building $building = null): void
    {
        if ($building?->exists) {
            $this->building = $building;
            $this->name = $building->name;
            $this->address = $building->address ?? '';
            $this->notes = $building->notes ?? '';
        }
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'photo' => ['nullable', 'image', 'max:5120'],
        ]);

        $building = $this->building ?? new Building;
        $building->fill([
            'name' => $data['name'],
            'address' => $data['address'] ?: null,
            'notes' => $data['notes'] ?: null,
        ]);

        if ($this->photo) {
            $old = $building->photo_path;
            $building->photo_path = $this->photo->store('buildings', 'public');
            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        $building->save();

        $this->redirectRoute('admin.buildings.show', $building, navigate: true);
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="$building ? route('admin.buildings.show', $building) : route('admin.home')"
               :label="$building ? $building->name : __('Buildings')" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$building ? __('Edit building') : __('Add building')" />

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <flux:input wire:model="name" :label="__('Name')" required dir="auto" />
            <flux:input wire:model="address" :label="__('Address')" dir="auto" />
            <flux:textarea wire:model="notes" :label="__('Notes')" rows="4" dir="auto" />

            <flux:field>
                <flux:label>{{ __('Photo') }}</flux:label>

                @if ($photo && $photo->isPreviewable())
                    <img src="{{ $photo->temporaryUrl() }}" class="aspect-video w-full rounded-2xl object-cover" alt="">
                @elseif ($building?->photoUrl())
                    <x-building-photo :building="$building" class="aspect-video w-full rounded-2xl" />
                @endif

                {{-- The native file input shows browser text ("Choose file") that is not translated, so it is hidden behind a labelled button. --}}
                <label class="flex h-12 cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-border px-4 text-[15px] font-semibold text-fg transition-colors hover:bg-fg/5 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-(--focus)">
                    <x-icon name="photo" :size="18" />
                    <span wire:loading.remove wire:target="photo">
                        {{ ($photo || $building?->photo_path) ? __('Change photo') : __('Choose photo') }}
                    </span>
                    <span wire:loading wire:target="photo">{{ __('Uploading…') }}</span>
                    <input type="file" wire:model="photo" accept="image/*" class="sr-only">
                </label>

                <flux:error name="photo" />
            </flux:field>

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" class="flex-1">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="$building ? route('admin.buildings.show', $building) : route('admin.home')">{{ __('Cancel') }}</x-button>
            </div>
        </form>
    </div>
</div>
