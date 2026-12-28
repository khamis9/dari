<?php

use App\Enums\Governorate;
use App\Enums\OptionList;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Livewire\Concerns\AddsOptions;
use App\Models\Option;
use App\Models\Property;
use App\Models\User;
use App\Support\AccountSetup;
use App\Support\Money;
use App\Support\Options;
use App\Validation\ClientRules;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/*
| Add or edit a property. Three kinds, each with its own fields:
| - a building: name, region, neighborhood, exact location, cadastral area, plot and block, photo, notes (its
|   units are added from it);
| - a unit of a building (of a type allowed for units): number, floor, area, section, client;
| - a standalone property (of a type allowed for them): client, name, region, neighborhood, location,
|   cadastral area, plot / section / block, floor, area, photo, notes.
| Units and standalone properties can be marked for sale, with an optional asking price (admins only).
| Types, regions, cadastral areas and neighborhoods are lists admins manage, and can add to from here.
*/
new #[Title('Property')] class extends Component {
    use AddsOptions, WithFileUploads;

    /** The building a new or edited unit belongs to; null for a building or a standalone property. */
    #[Locked]
    public ?Property $building = null;

    #[Locked]
    public ?Property $property = null;

    public string $type = 'building';

    /** New property from a client's page: that client, chosen already (?client=). */
    #[Url(as: 'client', except: '')]
    public string $forClient = '';

    public string $name = '';
    public string $region = '';
    public string $location = '';
    public string $neighborhood = '';
    public string $cadastral_area = '';
    public bool $for_sale = false;
    public string $asking_price = '';
    public string $cadastral_plot = '';
    public string $cadastral_section = '';
    public string $cadastral_block = '';
    public string $floor = '';
    public string $area = '';
    public string $notes = '';
    public $photo = null;

    /** "existing" = pick a client, "new" = create one inline. */
    public string $clientMode = 'existing';
    public string $client_id = '';
    public string $client_name = '';
    public string $client_phone = '';

    public bool $deleteBlocked = false;

    public function mount(?Property $building = null, ?Property $property = null): void
    {
        $property?->exists ? $this->authorize('update', $property) : $this->authorize('create', Property::class);

        if ($property?->exists) {
            $this->property = $property;
            $this->building = $property->building;
            $this->type = $property->type->value;
            $this->name = $property->name;
            $this->region = $property->region->value ?? '';
            $this->location = $property->location ?? '';
            $this->neighborhood = $property->neighborhood->value ?? '';
            $this->cadastral_area = $property->cadastral_area->value ?? '';
            $this->for_sale = (bool) $property->for_sale;
            $this->asking_price = $property->asking_price_cents === null ? '' : Money::toInput($property->asking_price_cents);
            $this->cadastral_plot = $property->cadastral_plot ?? '';
            $this->cadastral_section = $property->cadastral_section ?? '';
            $this->cadastral_block = $property->cadastral_block ?? '';
            $this->floor = $property->floor === null ? '' : (string) $property->floor;
            $this->area = $property->area === null ? '' : Property::formatArea($property->area);
            $this->notes = $property->notes ?? '';
            $this->client_id = (string) ($property->owner_id ?? '');
        } elseif ($building?->exists) {
            abort_unless($building->isBuilding(), 404);
            $this->building = $building;
            $this->type = PropertyType::Apartment->value;
        } else {
            $types = $this->types()->pluck('value');
            $asked = request()->query('type');
            $this->type = $types->contains($asked) ? $asked : PropertyType::Building->value;

            if ($this->forClient !== '' && $this->clients->contains('id', (int) $this->forClient)) {
                $this->client_id = $this->forClient;
                // A client owns properties, not buildings: the first standalone type.
                $this->type = $this->type === PropertyType::Building->value ? ($types[1] ?? $this->type) : $this->type;
            }
        }

        if ($this->clients->isEmpty()) {
            $this->clientMode = 'new';
        }
    }

    #[Computed]
    public function clients()
    {
        return User::where('role', Role::Client)->orderBy('name')->get(['id', 'name', 'phone']);
    }

    public function isUnit(): bool
    {
        return $this->building !== null;
    }

    public function isBuilding(): bool
    {
        return ! $this->isUnit() && $this->type === PropertyType::Building->value;
    }

    /**
     * Types this form may choose from: those allowed for units; a building stays a building; a standalone
     * property stays standalone; a new top-level property may be either. The type it has now is always one.
     *
     * @return Collection<int, Option>
     */
    public function types(): Collection
    {
        $building = Options::get(OptionList::PropertyType, PropertyType::Building);

        return match (true) {
            $this->isUnit() => Options::propertyTypes(unit: true, current: $this->property?->type->value),
            $this->property?->isBuilding() => collect([$building]),
            $this->property !== null => Options::propertyTypes(unit: false, current: $this->property->type->value),
            default => Options::propertyTypes(unit: false)->prepend($building),
        };
    }

    /** A list as this form offers it, with what the property has now even if it was hidden since. */
    public function choices(string $field): Collection
    {
        return Options::visible(OptionList::from($field), current: $this->property?->{$field}?->value);
    }

    protected function addableOptions(): array
    {
        $type = ['list' => OptionList::PropertyType, 'uses' => array_keys($this->uses())];

        if ($this->isUnit()) {
            return ['type' => $type];
        }

        return [
            ...($this->property?->isBuilding() ? [] : ['type' => $type]),
            'region' => ['list' => OptionList::Region],
            'cadastral_area' => ['list' => OptionList::CadastralArea],
            'neighborhood' => ['list' => OptionList::Neighborhood],
        ];
    }

    /** Where a type added here can be used: at least where this form needs it. */
    private function uses(): array
    {
        return $this->isUnit()
            ? ['units' => __('Units in a building'), 'both' => __('Units and standalone properties')]
            : ['standalone' => __('Standalone properties'), 'both' => __('Units and standalone properties')];
    }

    /** What x-picker needs to add an option to a field's list. */
    public function adding(string $field): array
    {
        return ['field' => $field] + match ($field) {
            'type' => ['uses' => $this->uses(), 'defaults' => ['use' => array_key_first($this->uses())]],
            'region' => [
                'groups' => array_map(fn (Governorate $g): array => ['value' => $g->value, 'label' => $g->label()], Governorate::cases()),
                'defaults' => ['group' => ''],
            ],
            default => [],
        };
    }

    public function save(): void
    {
        $this->property ? $this->authorize('update', $this->property) : $this->authorize('create', Property::class);

        // Phones often type Arabic digits and an Arabic decimal comma.
        $this->floor = trim(User::toLatinDigits($this->floor));
        $this->area = str_replace(['٫', ','], '.', trim(User::toLatinDigits($this->area)));

        $building = $this->isBuilding();
        $unit = $this->isUnit();

        $rules = [
            'type' => ['required', Rule::in($this->types()->pluck('value'))],
            'name' => ['required', 'string', $unit ? 'max:50' : 'max:255'],
            'cadastral_plot' => ['nullable', 'string', 'max:30'],
            'cadastral_section' => ['nullable', 'string', 'max:30'],
            'cadastral_block' => ['nullable', 'string', 'max:30'],
        ];

        if ($unit) {
            $rules['name'][] = Rule::unique('properties', 'name')->where('building_id', $this->building->id)->ignore($this->property?->id);
        } else {
            $rules['region'] = ['required', Rule::in($this->choices('region')->pluck('value'))];
            $rules['location'] = ['nullable', 'string', 'max:255'];
            $rules['neighborhood'] = ['nullable', Rule::in($this->choices('neighborhood')->pluck('value'))];
            $rules['cadastral_area'] = ['nullable', Rule::in($this->choices('cadastral_area')->pluck('value'))];
            $rules['notes'] = ['nullable', 'string', 'max:5000'];
            $rules['photo'] = Property::photoRules();
        }

        $askingCents = ! $building && $this->for_sale && trim($this->asking_price) !== '' ? Money::parse($this->asking_price) : null;

        if (! $building) {
            $rules['for_sale'] = ['boolean'];

            if ($this->for_sale) {
                $rules['asking_price'] = ['nullable', function (string $attribute, mixed $value, Closure $fail) use ($askingCents): void {
                    if ($askingCents === null || $askingCents <= 0) {
                        $fail(__('Enter an amount like 125 or 125.50.'));
                    }
                }];
            }

            $rules['floor'] = ['nullable', 'integer', 'between:-10,200'];
            // A unit's area splits the building's expenses: it is required there.
            $rules['area'] = [$unit ? 'required' : 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999.99'];
            $rules['clientMode'] = ['required', Rule::in(['existing', 'new'])];

            if ($this->clientMode === 'new') {
                $rules['client_name'] = ['required', 'string', 'max:255'];
                // Someone who is already responsible for a building keeps that account: it becomes a client's.
                $rules['client_phone'] = ClientRules::phone(User::forNewClient($this->client_phone)->id);
            } else {
                $rules['client_id'] = ['required', Rule::exists('users', 'id')->where('role', Role::Client->value)];
            }
        }

        $this->validate($rules, Property::photoMessages(), [
            'name' => $unit ? __('Unit number') : __('Name'),
            'type' => __('Type'),
            'region' => __('Region'),
            'neighborhood' => __('Neighborhood'),
            'cadastral_area' => __('Cadastral area'),
            'asking_price' => __('Asking price (USD)'),
            'floor' => __('Floor'),
            'area' => __('Area (m²)'),
            'client_id' => __('Client'),
            'client_name' => __('Name'),
            'client_phone' => __('Phone'),
        ]);

        $newClient = null;
        $needsLink = true;

        $property = DB::transaction(function () use (&$newClient, &$needsLink, $building, $unit, $askingCents) {
            $ownerId = null;

            if (! $building && $this->clientMode === 'new') {
                // No password: the client creates their own from the setup link sent on WhatsApp.
                $newClient = User::forNewClient($this->client_phone);
                $needsLink = ! $newClient->exists || $newClient->isDeactivated();
                if (! $newClient->exists) {
                    $newClient->fill([
                        'phone' => $this->client_phone,
                        'username' => User::uniqueUsernameFromPhone($this->client_phone),
                        'password' => Str::random(64),
                    ]);
                }
                $newClient->name = trim($this->client_name);
                $newClient->forceFill(['role' => Role::Client, 'deactivated_at' => null])->save();
                $ownerId = $newClient->id;
            } elseif (! $building) {
                $ownerId = (int) $this->client_id;
            }

            $property = $this->property ?? new Property;
            $property->fill([
                'type' => $this->type,
                'building_id' => $this->building?->id,
                'owner_id' => $ownerId,
                'name' => trim($this->name),
                'region' => $unit ? null : $this->region,
                'location' => $unit ? null : ($this->location ?: null),
                'neighborhood' => $unit ? null : ($this->neighborhood ?: null),
                'cadastral_area' => $unit ? null : ($this->cadastral_area ?: null),
                'for_sale' => ! $building && $this->for_sale,
                'asking_price_cents' => $askingCents,
                'cadastral_plot' => $unit ? null : ($this->cadastral_plot ?: null),
                'cadastral_section' => $building ? null : ($this->cadastral_section ?: null),
                'cadastral_block' => $unit ? null : ($this->cadastral_block ?: null),
                'floor' => $building || $this->floor === '' ? null : (int) $this->floor,
                'area' => $building || $this->area === '' ? null : $this->area,
                'notes' => $unit ? $property->notes : ($this->notes ?: null),
            ]);

            $old = null;

            if (! $unit && $this->photo) {
                $old = $property->photo_path;
                // store() names the file with a random hash and the extension of its real (sniffed) type.
                $property->photo_path = $this->photo->store('properties', 'public');
            }

            $property->save();

            // The old photo goes only once the new one is saved.
            if ($old) {
                DB::afterCommit(fn () => Storage::disk('public')->delete($old));
            }

            return $property;
        });

        // A new client: their page, with "Send invite on WhatsApp" ready.
        if ($newClient !== null) {
            if ($needsLink) {
                session()->flash('setup_link.'.$newClient->id, AccountSetup::newLink($newClient));
            }

            $this->redirectRoute('admin.clients.show', $newClient, navigate: true);

            return;
        }

        match (true) {
            $property->isBuilding() => $this->redirectRoute('admin.buildings.show', $property, navigate: true),
            $unit && $this->property === null => $this->redirectRoute('admin.buildings.show', $property->building_id, navigate: true),
            default => $this->redirectRoute('admin.properties.show', $property, navigate: true),
        };
    }

    public function delete(): void
    {
        abort_unless($this->property !== null && ! $this->property->isBuilding(), 404);
        $this->authorize('delete', $this->property);

        Flux::modal('delete-property')->close();

        if ($this->property->hasMoneyHistory()) {
            $this->deleteBlocked = true;

            return;
        }

        $this->property->delete();

        $this->building
            ? $this->redirectRoute('admin.buildings.show', $this->building, navigate: true)
            : $this->redirectRoute('admin.home', navigate: true);
    }
}; ?>

@php
    $unit = $this->isUnit();
    $isBuilding = $this->isBuilding();
    $show = $property
        ? ($property->isBuilding() ? route('admin.buildings.show', $property) : route('admin.properties.show', $property))
        : ($building ? route('admin.buildings.show', $building) : ($forClient !== '' ? route('admin.clients.show', $forClient) : route('admin.home')));
    $title = match (true) {
        $unit => $property ? __('Edit unit') : __('Add unit'),
        (bool) $property => $isBuilding ? __('Edit building') : __('Edit property'),
        default => __('Add property'),
    };
    $crumbs = [[__('Properties'), route('admin.home')]];
    if ($building) {
        $crumbs[] = [$building->name, route('admin.buildings.show', $building)];
    }
    if ($property) {
        $crumbs[] = [$property->label(), $show];
    }
    $crumbs[] = [$title, null];
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$show" :label="$building?->name ?? ($property?->name ?? __('Properties'))" :crumbs="$crumbs" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$title" />

        @if ($deleteBlocked)
            <x-notice :heading="__('This property cannot be deleted.')">
                {{ __('It has expenses or payments recorded. Its money history must be kept.') }}
            </x-notice>
        @endif

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            @unless ($property?->isBuilding())
                <x-picker wire:model.live="type" :label="__('Type')" :options="$this->types()->map->toPicker()" :add="$this->adding('type')" data-test="property-type" />
            @endunless

            @if (! $isBuilding)
                <flux:fieldset class="flex flex-col gap-3 [&>[data-flux-legend]]:mb-0!">
                    <flux:legend>{{ __('Client') }}</flux:legend>

                    <flux:radio.group wire:model.live="clientMode" variant="segmented">
                        <flux:radio value="existing" :label="__('Existing client')" :disabled="$this->clients->isEmpty()" />
                        <flux:radio value="new" :label="__('New client')" />
                    </flux:radio.group>

                    @if ($clientMode === 'existing')
                        <x-picker wire:model="client_id" :label="__('Client')" :placeholder="__('Choose a client')" :options="User::pickerItems($this->clients)" data-test="property-client" />
                    @else
                        <flux:input wire:model="client_name" :label="__('Name')" required autocomplete="off" />
                        <x-phone-input wire:model="client_phone" :label="__('Phone')"
                                    :description="__('Lebanese number, or international with + and country code')" />
                        <p class="text-[13.5px] leading-relaxed text-muted">{{ __('After saving, send the client an invite on WhatsApp to create their own password.') }}</p>
                    @endif
                </flux:fieldset>
            @endif

            <flux:input wire:model="name" :label="$unit ? __('Unit number') : __('Name')" :placeholder="$unit ? __('e.g. 3B') : null" required />

            @unless ($unit)
                @php($none = [['value' => '', 'label' => __('Not set')]])
                <x-picker wire:model="region" :label="__('Region')" :placeholder="__('Choose a region')" required :options="$this->choices('region')->map->toPicker()" :add="$this->adding('region')" data-test="region" />
                <x-picker wire:model="neighborhood" :label="__('Neighborhood')" :options="[...$none, ...$this->choices('neighborhood')->map->toPicker()]" :add="$this->adding('neighborhood')" data-test="neighborhood" />
                <flux:input wire:model="location" :label="__('Exact location')" :description="__('Street, building, landmark or a map link')" />
                <x-picker wire:model="cadastral_area" :label="__('Cadastral area')" :options="[...$none, ...$this->choices('cadastral_area')->map->toPicker()]" :add="$this->adding('cadastral_area')" data-test="cadastral-area" />
            @endunless

            {{-- Cadastral number: عقار / القسم / بلوك. A building has the plot and block, a unit its section. --}}
            <flux:fieldset class="flex flex-col gap-3 [&>[data-flux-legend]]:mb-0!">
                <flux:legend>{{ __('Cadastral number') }}</flux:legend>
                <div @class(['grid gap-3', 'grid-cols-3' => ! $unit && ! $isBuilding, 'grid-cols-2' => $isBuilding, 'grid-cols-1' => $unit])>
                    @unless ($unit)
                        <flux:input wire:model="cadastral_plot" :label="__('Plot (cadastral)')" dir="auto" />
                    @endunless
                    @unless ($isBuilding)
                        <flux:input wire:model="cadastral_section" :label="__('Section (cadastral)')" dir="auto" />
                    @endunless
                    @unless ($unit)
                        <flux:input wire:model="cadastral_block" :label="__('Block (cadastral)')" dir="auto" />
                    @endunless
                </div>
            </flux:fieldset>

            @unless ($isBuilding)
                <div class="grid grid-cols-2 gap-3">
                    <flux:input wire:model="floor" :label="__('Floor')" inputmode="numeric" dir="ltr" />
                    <flux:input wire:model="area" :label="__('Area (m²)')" inputmode="decimal" :required="$unit" dir="ltr" />
                </div>
            @endunless

            @unless ($isBuilding)
                <div class="flex flex-col gap-3" data-test="sale">
                    <flux:checkbox wire:model.live="for_sale" :label="__('For sale')" />

                    @if ($for_sale)
                        <flux:input wire:model="asking_price" :label="__('Asking price (USD)')" :description="__('Optional. Only admins see that it is for sale, and the price.')"
                                    inputmode="decimal" dir="ltr" placeholder="0.00" data-test="asking-price" />
                    @endif
                </div>
            @endunless

            @unless ($unit)
                <flux:textarea wire:model="notes" :label="__('Notes')" rows="4" />

                <flux:field>
                    <flux:label>{{ __('Photo') }}</flux:label>

                    @if ($photo && $photo->isPreviewable())
                        <img src="{{ $photo->temporaryUrl() }}" class="aspect-video w-full rounded-2xl object-cover" alt="">
                    @elseif ($property?->photoUrl())
                        <x-property-photo :property="$property" class="aspect-video w-full rounded-2xl" />
                    @endif

                    {{--
                        The native file input shows browser text ("Choose file") that is not translated, so it is hidden
                        behind a labelled button: a small black button (gold icon) like "Add" on the home screen.
                    --}}
                    <label class="inline-flex h-11 cursor-pointer items-center justify-center gap-1.5 justify-self-start rounded-xl bg-btn px-4 text-sm font-semibold whitespace-nowrap text-btn-fg transition-[background-color,transform] duration-150 select-none hover:bg-btn-hover focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-(--focus) active:translate-y-px">
                        <x-icon name="photo" :size="16" class="text-gold" />
                        <span wire:loading.remove wire:target="photo">
                            {{ ($photo || $property?->photo_path) ? __('Change photo') : __('Choose photo') }}
                        </span>
                        <span wire:loading wire:target="photo">{{ __('Uploading…') }}</span>
                        <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="sr-only">
                    </label>

                    <flux:error name="photo" />
                </flux:field>
            @endunless

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" class="flex-1">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="$show">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($property && ! $property->isBuilding())
            <x-delete-action name="delete-property" :label="__('Delete property')"
                             :heading="__('Delete this property?')" :text="__('This cannot be undone.')" />
        @endif
    </div>
</div>
