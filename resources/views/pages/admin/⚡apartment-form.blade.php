<?php

use App\Validation\OwnerRules;
use App\Enums\Role;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\User;
use App\Support\AccountSetup;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Apartment')] class extends Component {
    public Building $building;
    public ?Apartment $apartment = null;

    public string $number = '';
    public string $floor = '';
    public string $area = '';

    /** "existing" = pick an owner, "new" = create one inline. */
    public string $ownerMode = 'existing';
    public string $owner_id = '';
    public string $owner_name = '';
    public string $owner_phone = '';

    public bool $deleteBlocked = false;

    public function mount(?Building $building = null, ?Apartment $apartment = null): void
    {
        $apartment?->exists ? $this->authorize('update', $apartment) : $this->authorize('create', Apartment::class);

        if ($apartment?->exists) {
            $this->apartment = $apartment;
            $this->building = $apartment->building;
            $this->number = $apartment->number;
            $this->floor = $apartment->floor === null ? '' : (string) $apartment->floor;
            $this->area = Apartment::formatArea($apartment->area);
            $this->owner_id = (string) ($apartment->owner_id ?? '');
        } else {
            $this->building = $building;
        }

        if ($this->owners->isEmpty()) {
            $this->ownerMode = 'new';
        }
    }

    #[Computed]
    public function owners()
    {
        return User::where('role', Role::Owner)->orderBy('name')->get(['id', 'name', 'phone']);
    }

    public function save(): void
    {
        $this->apartment ? $this->authorize('update', $this->apartment) : $this->authorize('create', Apartment::class);

        // Phones often type Arabic digits and an Arabic decimal comma.
        $this->floor = trim(User::toLatinDigits($this->floor));
        $this->area = str_replace(['٫', ','], '.', trim(User::toLatinDigits($this->area)));

        $rules = [
            'number' => ['required', 'string', 'max:50',
                Rule::unique('apartments', 'number')->where('building_id', $this->building->id)->ignore($this->apartment?->id)],
            'floor' => ['nullable', 'integer', 'between:-10,200'],
            'area' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999.99'],
            'ownerMode' => ['required', Rule::in(['existing', 'new'])],
        ];

        if ($this->ownerMode === 'new') {
            $rules['owner_name'] = ['required', 'string', 'max:255'];
            $rules['owner_phone'] = OwnerRules::phone();
        } else {
            $rules['owner_id'] = ['required', Rule::exists('users', 'id')->where('role', Role::Owner->value)];
        }

        $this->validate($rules, [], [
            'number' => __('Apartment'),
            'floor' => __('Floor'),
            'area' => __('Area (m²)'),
            'owner_id' => __('Owner'),
            'owner_name' => __('Name'),
            'owner_phone' => __('Phone'),
        ]);

        $newOwner = null;

        $apartment = DB::transaction(function () use (&$newOwner) {
            if ($this->ownerMode === 'new') {
                // No password: the owner creates their own from the setup link sent on WhatsApp.
                $newOwner = new User([
                    'name' => trim($this->owner_name),
                    'phone' => $this->owner_phone,
                    'username' => User::uniqueUsernameFromPhone($this->owner_phone),
                    'password' => Str::random(64),
                ]);
                $newOwner->role = Role::Owner;
                $newOwner->save();
                $ownerId = $newOwner->id;
            } else {
                $ownerId = (int) $this->owner_id;
            }

            $apartment = $this->apartment ?? new Apartment(['building_id' => $this->building->id]);
            $apartment->fill([
                'number' => trim($this->number),
                'floor' => $this->floor === '' ? null : (int) $this->floor,
                'area' => $this->area,
                'owner_id' => $ownerId,
            ])->save();

            return $apartment;
        });

        // A new owner: their page, with "Send invite on WhatsApp" ready.
        if ($newOwner !== null) {
            session()->flash('setup_link.'.$newOwner->id, AccountSetup::newLink($newOwner));

            $this->redirectRoute('admin.owners.edit', $newOwner, navigate: true);

            return;
        }

        $this->apartment
            ? $this->redirectRoute('admin.apartments.show', $apartment, navigate: true)
            : $this->redirectRoute('admin.buildings.show', $apartment->building_id, navigate: true);
    }

    public function delete(): void
    {
        abort_unless($this->apartment !== null, 404);
        $this->authorize('delete', $this->apartment);

        Flux::modal('delete-apartment')->close();

        if ($this->apartment->hasMoneyHistory()) {
            $this->deleteBlocked = true;

            return;
        }

        $this->apartment->delete();

        $this->redirectRoute('admin.buildings.show', $this->building, navigate: true);
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="$apartment ? route('admin.apartments.show', $apartment) : route('admin.buildings.show', $building)"
               :label="$building->name"
               :crumbs="$apartment
                   ? [[__('Buildings'), route('admin.home')], [$building->name, route('admin.buildings.show', $building)], [__('Apartment').' '.$apartment->number, route('admin.apartments.show', $apartment)], [__('Edit apartment'), null]]
                   : [[__('Buildings'), route('admin.home')], [$building->name, route('admin.buildings.show', $building)], [__('Add apartment'), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$apartment ? __('Edit apartment') : __('Add apartment')" />

        @if ($deleteBlocked)
            <x-notice :heading="__('This apartment cannot be deleted.')">
                {{ __('It has expenses or payments recorded. Its money history must be kept.') }}
            </x-notice>
        @endif

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <flux:input wire:model="number" :label="__('Apartment')" :placeholder="__('e.g. 3B')" required />

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="floor" :label="__('Floor')" inputmode="numeric" dir="ltr" />
                <flux:input wire:model="area" :label="__('Area (m²)')" inputmode="decimal" required dir="ltr" />
            </div>

            <flux:fieldset class="flex flex-col gap-3 [&>[data-flux-legend]]:mb-0!">
                <flux:legend>{{ __('Owner') }}</flux:legend>

                <flux:radio.group wire:model.live="ownerMode" variant="segmented">
                    <flux:radio value="existing" :label="__('Existing owner')" :disabled="$this->owners->isEmpty()" />
                    <flux:radio value="new" :label="__('New owner')" />
                </flux:radio.group>

                @if ($ownerMode === 'existing')
                    <flux:select wire:model="owner_id" :label="__('Owner')">
                        <flux:select.option value="">{{ __('Choose an owner') }}</flux:select.option>
                        @foreach ($this->owners as $owner)
                            <flux:select.option value="{{ $owner->id }}">{{ $owner->name }} · &#x2066;{{ \App\Models\User::displayPhone($owner->phone) }}&#x2069;</flux:select.option>
                        @endforeach
                    </flux:select>
                @else
                    <flux:input wire:model="owner_name" :label="__('Name')" required autocomplete="off" />
                    <flux:input wire:model="owner_phone" :label="__('Phone')" type="tel" inputmode="tel" required dir="ltr" autocomplete="off"
                                :description="__('Lebanese number, or international with + and country code')" />
                    <p class="text-[13.5px] leading-relaxed text-muted">{{ __('After saving, send the owner an invite on WhatsApp to create their own password.') }}</p>
                @endif
            </flux:fieldset>

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" class="flex-1">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="$apartment ? route('admin.apartments.show', $apartment) : route('admin.buildings.show', $building)">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($apartment)
            <x-delete-action name="delete-apartment" :label="__('Delete apartment')"
                             :heading="__('Delete this apartment?')" :text="__('This cannot be undone.')" />
        @endif
    </div>
</div>
