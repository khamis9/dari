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
    <flux:heading size="xl" level="1" class="font-heading text-[1.75rem]! leading-tight font-semibold sm:text-[2rem]!">
        {{ $building ? __('Edit building') : __('Add building') }}
    </flux:heading>

    <form wire:submit="save" class="surface-card space-y-5 p-5 sm:p-6">
        <flux:input wire:model="name" :label="__('Name')" required dir="auto" />
        <flux:input wire:model="address" :label="__('Address')" dir="auto" />
        <flux:textarea wire:model="notes" :label="__('Notes')" rows="4" dir="auto" />

        <flux:field>
            <flux:label>{{ __('Photo') }}</flux:label>

            @if ($photo && $photo->isPreviewable())
                <img src="{{ $photo->temporaryUrl() }}" class="aspect-video w-full rounded-lg object-cover" alt="">
            @elseif ($building?->photoUrl())
                <x-building-photo :building="$building" class="aspect-video w-full rounded-lg" />
            @endif

            {{-- The native file input shows browser text ("Choose file") that is not translated, so it is hidden behind a labelled button. --}}
            <label class="flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border border-border bg-card px-4 text-sm font-medium text-foreground shadow-soft transition-colors hover:bg-muted focus-within:ring-[3px] focus-within:ring-ring/45 active:translate-y-px">
                <flux:icon.photo variant="mini" class="shrink-0" />
                <span wire:loading.remove wire:target="photo">
                    {{ ($photo || $building?->photo_path) ? __('Change photo') : __('Choose photo') }}
                </span>
                <span wire:loading wire:target="photo">{{ __('Uploading…') }}</span>
                <input type="file" wire:model="photo" accept="image/*" class="sr-only">
            </label>

            <flux:error name="photo" />
        </flux:field>

        <div class="flex gap-3 pt-1">
            <flux:button type="submit" variant="primary" class="flex-1">{{ __('Save') }}</flux:button>
            <flux:button :href="$building ? route('admin.buildings.show', $building) : route('admin.home')" wire:navigate>
                {{ __('Cancel') }}
            </flux:button>
        </div>
    </form>
</section>
