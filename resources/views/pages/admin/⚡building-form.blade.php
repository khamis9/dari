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

<section class="mx-auto w-full max-w-xl space-y-6">
    <flux:heading size="xl" level="1">
        {{ $building ? __('Edit building') : __('Add building') }}
    </flux:heading>

    <form wire:submit="save" class="space-y-5">
        <flux:input wire:model="name" :label="__('Name')" required class="h-11" />
        <flux:input wire:model="address" :label="__('Address')" />
        <flux:textarea wire:model="notes" :label="__('Notes')" rows="4" />

        <div class="space-y-2">
            <flux:input type="file" wire:model="photo" accept="image/*" :label="__('Photo')" />
            @if ($photo && $photo->isPreviewable())
                <img src="{{ $photo->temporaryUrl() }}" class="aspect-video w-full rounded-lg object-cover" alt="">
            @elseif ($building?->photoUrl())
                <x-building-photo :building="$building" class="aspect-video w-full rounded-lg" />
            @endif
        </div>

        <div class="flex gap-3">
            <flux:button type="submit" variant="primary" class="h-11 flex-1">{{ __('Save') }}</flux:button>
            <flux:button class="h-11" :href="$building ? route('admin.buildings.show', $building) : route('admin.home')" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>
        </div>
    </form>
</section>
