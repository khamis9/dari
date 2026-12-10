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
        $building?->exists ? $this->authorize('update', $building) : $this->authorize('create', Building::class);

        if ($building?->exists) {
            $this->building = $building;
            $this->name = $building->name;
            $this->address = $building->address ?? '';
            $this->notes = $building->notes ?? '';
        }
    }

    public function save(): void
    {
        $this->building ? $this->authorize('update', $this->building) : $this->authorize('create', Building::class);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'photo' => Building::photoRules(),
        ], Building::photoMessages());

        $building = $this->building ?? new Building;
        $building->fill([
            'name' => $data['name'],
            'address' => $data['address'] ?: null,
            'notes' => $data['notes'] ?: null,
        ]);

        $old = null;

        if ($this->photo) {
            $old = $building->photo_path;
            // store() names the file with a random hash and the extension of its real (sniffed) type.
            $building->photo_path = $this->photo->store('buildings', 'public');
        }

        $building->save();

        // The old photo goes only once the new one is saved.
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        $this->redirectRoute('admin.buildings.show', $building, navigate: true);
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="$building ? route('admin.buildings.show', $building) : route('admin.home')"
               :label="$building ? $building->name : __('Buildings')"
               :crumbs="$building
                   ? [[__('Buildings'), route('admin.home')], [$building->name, route('admin.buildings.show', $building)], [__('Edit building'), null]]
                   : [[__('Buildings'), route('admin.home')], [__('Add building'), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$building ? __('Edit building') : __('Add building')" />

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:input wire:model="address" :label="__('Address')" />
            <flux:textarea wire:model="notes" :label="__('Notes')" rows="4" />

            <flux:field>
                <flux:label>{{ __('Photo') }}</flux:label>

                @if ($photo && $photo->isPreviewable())
                    <img src="{{ $photo->temporaryUrl() }}" class="aspect-video w-full rounded-2xl object-cover" alt="">
                @elseif ($building?->photoUrl())
                    <x-building-photo :building="$building" class="aspect-video w-full rounded-2xl" />
                @endif

                {{--
                    The native file input shows browser text ("Choose file") that is not translated, so it is hidden
                    behind a labelled button: a small black button (gold icon) like "Add" on the home screen.
                --}}
                <label class="inline-flex h-11 cursor-pointer items-center justify-center gap-1.5 justify-self-start rounded-xl bg-btn px-4 text-sm font-semibold whitespace-nowrap text-btn-fg transition-[background-color,transform] duration-150 select-none hover:bg-btn-hover focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-(--focus) active:translate-y-px">
                    <x-icon name="photo" :size="16" class="text-gold" />
                    <span wire:loading.remove wire:target="photo">
                        {{ ($photo || $building?->photo_path) ? __('Change photo') : __('Choose photo') }}
                    </span>
                    <span wire:loading wire:target="photo">{{ __('Uploading…') }}</span>
                    <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="sr-only">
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
