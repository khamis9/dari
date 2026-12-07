<?php

use App\Concerns\OwnerValidationRules;
use App\Enums\Role;
use App\Models\Apartment;
use App\Models\Building;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Apartment')] class extends Component {
    use OwnerValidationRules;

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
    public string $owner_password = '';

    public bool $deleteBlocked = false;

    public function mount(?Building $building = null, ?Apartment $apartment = null): void
    {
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
            $rules['owner_phone'] = $this->ownerPhoneRules();
            $rules['owner_password'] = $this->ownerPasswordRules();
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
            'owner_password' => __('Password'),
        ]);

        $apartment = DB::transaction(function () {
            if ($this->ownerMode === 'new') {
                $owner = new User([
                    'name' => trim($this->owner_name),
                    'phone' => $this->owner_phone,
                    'username' => User::uniqueUsernameFromPhone($this->owner_phone),
                    'password' => $this->owner_password,
                ]);
                $owner->role = Role::Owner;
                $owner->save();
                $ownerId = $owner->id;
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

        $this->apartment
            ? $this->redirectRoute('admin.apartments.show', $apartment, navigate: true)
            : $this->redirectRoute('admin.buildings.show', $apartment->building_id, navigate: true);
    }

    public function delete(): void
    {
        Flux::modal('delete-apartment')->close();

        if ($this->apartment->hasMoneyHistory()) {
            $this->deleteBlocked = true;

            return;
        }

        $this->apartment->delete();

        $this->redirectRoute('admin.buildings.show', $this->building, navigate: true);
    }
}; ?>

<section class="mx-auto w-full max-w-xl space-y-6">
    <div class="space-y-1">
        <flux:heading size="xl" level="1" class="font-heading text-[1.75rem]! leading-tight font-semibold sm:text-[2rem]!">
            {{ $apartment ? __('Edit apartment') : __('Add apartment') }}
        </flux:heading>
        <flux:text class="wrap-anywhere"><bdi>{{ $building->name }}</bdi></flux:text>
    </div>

    @if ($deleteBlocked)
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="__('This apartment cannot be deleted.')">
            <flux:callout.text>{{ __('It has expenses or payments recorded. Its money history must be kept.') }}</flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="save" class="surface-card space-y-5 p-5 sm:p-6">
        <flux:input wire:model="number" :label="__('Apartment')" :placeholder="__('e.g. 3B')" required dir="auto" />

        <div class="grid grid-cols-2 gap-3">
            <flux:input wire:model="floor" :label="__('Floor')" inputmode="numeric" dir="ltr" />
            <flux:input wire:model="area" :label="__('Area (m²)')" inputmode="decimal" required dir="ltr" />
        </div>

        <flux:fieldset class="space-y-4">
            <flux:legend>{{ __('Owner') }}</flux:legend>

            <flux:radio.group wire:model.live="ownerMode" variant="segmented">
                <flux:radio value="existing" :label="__('Existing owner')" :disabled="$this->owners->isEmpty()" />
                <flux:radio value="new" :label="__('New owner')" />
            </flux:radio.group>

            @if ($ownerMode === 'existing')
                <flux:select wire:model="owner_id" :label="__('Owner')">
                    <flux:select.option value="">{{ __('Choose an owner') }}</flux:select.option>
                    @foreach ($this->owners as $owner)
                        <flux:select.option value="{{ $owner->id }}">{{ $owner->name }} · {{ $owner->phone }}</flux:select.option>
                    @endforeach
                </flux:select>
            @else
                <flux:input wire:model="owner_name" :label="__('Name')" required dir="auto" autocomplete="off" />
                <flux:input wire:model="owner_phone" :label="__('Phone')" type="tel" inputmode="tel" required dir="ltr" autocomplete="off" />
                <flux:input wire:model="owner_password" :label="__('Password')" type="password" viewable required autocomplete="new-password"
                            :description="__('The owner logs in with this phone number and password.')" />
            @endif
        </flux:fieldset>

        <div class="flex gap-3 pt-1">
            <flux:button type="submit" variant="primary" class="flex-1">{{ __('Save') }}</flux:button>
            <flux:button :href="$apartment ? route('admin.apartments.show', $apartment) : route('admin.buildings.show', $building)" wire:navigate>{{ __('Cancel') }}</flux:button>
        </div>
    </form>

    @if ($apartment)
        <div class="pt-2">
            <flux:modal.trigger name="delete-apartment">
                <flux:button variant="ghost" icon="trash" class="w-full text-danger! hover:bg-danger-soft!">{{ __('Delete apartment') }}</flux:button>
            </flux:modal.trigger>
        </div>

        <flux:modal name="delete-apartment" class="w-[calc(100vw-2rem)] max-w-sm">
            <div class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg" class="font-heading text-xl! font-semibold">{{ __('Delete this apartment?') }}</flux:heading>
                    <flux:text>{{ __('This cannot be undone.') }}</flux:text>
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
