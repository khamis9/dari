<?php

use App\Enums\OptionList;
use App\Enums\ServiceFrequency;
use App\Enums\ServiceStatus;
use App\Livewire\Concerns\AddsOptions;
use App\Livewire\Concerns\PicksDocuments;
use App\Models\Attachment;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use App\Support\Money;
use App\Support\Options;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Add or edit a service: what it is (type and kind), for which property or client, how often, its next date,
| status and usual cost. Opened from a property, a client or a tracking list, it starts with that chosen.
| Types and kinds are lists admins manage, and can add to from here.
*/
new #[Title('Service')] class extends Component {
    use AddsOptions, PicksDocuments;

    #[Locked]
    public ?Service $service = null;

    /** Whom it is for: property or client. Fixed once something was recorded. */
    public string $for = 'property';
    public string $property_id = '';
    public string $client_id = '';

    public string $type = '';
    public string $subtype = '';
    public string $title = '';
    public string $frequency = 'monthly';
    public string $next_on = '';
    public string $status = 'planned';
    public string $cost = '';
    public string $notes = '';

    public function mount(?Service $service = null): void
    {
        if ($service?->exists) {
            $this->authorize('update', $service);

            $this->service = $service;
            $this->for = $service->property_id !== null ? 'property' : 'client';
            $this->property_id = (string) $service->property_id;
            $this->client_id = (string) $service->client_id;
            $this->type = $service->type->value;
            $this->subtype = $service->subtype->value;
            $this->title = (string) $service->title;
            $this->frequency = $service->frequency->value;
            $this->next_on = (string) $service->openItem?->due_on?->toDateString();
            $this->status = $service->status->value;
            $this->cost = $service->cost_cents === null ? '' : Money::toInput($service->cost_cents);
            $this->notes = (string) $service->notes;

            return;
        }

        $this->authorize('create', Service::class);

        $property = Property::query()->find(request()->integer('property'));
        $client = User::query()->where('role', 'client')->find(request()->integer('client'));
        $subtype = Options::find(OptionList::ServiceSubtype, (string) request()->query('subtype'));

        $this->for = $property === null && $client !== null ? 'client' : 'property';
        $this->property_id = (string) $property?->id;
        $this->client_id = (string) $client?->id;

        if ($subtype === null || $subtype->isHidden() || $subtype->type()->isHidden()) {
            $this->type = (string) $this->types()->first()?->value;
            $this->subtype = (string) $this->subtypes()->first()?->value;

            return;
        }

        $this->type = $subtype->type()->value;
        $this->subtype = $subtype->value;
    }

    /** What the form offers, with what the service has now even if it was hidden since. */
    public function types(): Collection
    {
        return Options::visible(OptionList::ServiceType, current: $this->service?->type->value);
    }

    /** The kinds of the chosen type. */
    public function subtypes(): Collection
    {
        return Options::visible(OptionList::ServiceSubtype, $this->type, $this->service?->subtype->value);
    }

    protected function addableOptions(): array
    {
        return [
            'type' => ['list' => OptionList::ServiceType],
            // Under a type that exists only.
            ...(Options::find(OptionList::ServiceType, $this->type) ? ['subtype' => ['list' => OptionList::ServiceSubtype, 'parent' => $this->type]] : []),
        ];
    }

    protected function optionAdded(string $field): void
    {
        if ($field === 'type') {
            $this->updatedType();
        }
    }

    /** Another type: its first kind, so the two always match. */
    public function updatedType(): void
    {
        $this->subtype = (string) $this->subtypes()->first()?->value;
        $this->resetErrorBag('subtype');
    }

    /** Buildings, each followed by its units, then the standalone properties. */
    #[Computed]
    public function properties()
    {
        return Property::query()->with('building:id,name', 'owner:id,name')->get()
            ->sortBy(fn (Property $p): string => implode('|', [$p->isStandalone() ? 1 : 0, $p->building?->name ?? $p->name, $p->isBuilding() ? 0 : 1, $p->name]), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    #[Computed]
    public function clients()
    {
        return User::query()->where('role', 'client')->orderBy('name')->get();
    }

    /** What something was recorded (and maybe charged) for does not change afterwards. */
    #[Computed]
    public function placeLocked(): bool
    {
        return $this->service !== null && $this->service->items()->whereNotNull('done_on')->exists();
    }

    public function save(): void
    {
        $this->service ? $this->authorize('update', $this->service) : $this->authorize('create', Service::class);

        foreach (['title', 'cost', 'notes'] as $field) {
            $this->{$field} = trim($this->{$field});
        }

        $frequency = ServiceFrequency::tryFrom($this->frequency);
        $subtype = Options::find(OptionList::ServiceSubtype, $this->subtype);
        $active = $this->service === null || (ServiceStatus::tryFrom($this->status)?->isActive() ?? true);
        $locked = $this->placeLocked;

        $this->validate([
            'for' => ['required', Rule::in(['property', 'client'])],
            'property_id' => $locked || $this->for !== 'property' ? [] : ['required', Rule::exists('properties', 'id')],
            'client_id' => $locked || $this->for !== 'client' ? [] : ['required', Rule::exists('users', 'id')->where('role', 'client')],
            'type' => ['required', Rule::in($this->types()->pluck('value'))],
            'subtype' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                if (! $this->subtypes()->contains('value', $value)) {
                    $fail(__('Choose a kind of this type.'));
                }
            }],
            'title' => [Rule::requiredIf($subtype?->isOther() ?? false), 'string', 'max:255'],
            'frequency' => ['required', Rule::enum(ServiceFrequency::class)],
            'next_on' => [Rule::requiredIf($active && ($frequency?->isScheduled() ?? false)), 'nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::enum(ServiceStatus::class)],
            'cost' => ['nullable', function (string $attribute, mixed $value, Closure $fail): void {
                $cents = Money::parse((string) $value);

                if ($cents === null || $cents <= 0) {
                    $fail(__('Enter an amount like 125 or 125.50.'));
                } elseif ($cents > 100_000_000) {
                    $fail(__('The amount cannot be more than $1,000,000.'));
                }
            }],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...$this->documentRules(),
        ], [
            'title.required' => __('Type what the service is.'),
            'property_id.required' => __('Choose a property.'),
            'client_id.required' => __('Choose a client.'),
        ], [
            'property_id' => __('Property'),
            'client_id' => __('Client'),
            'type' => __('Type'),
            'subtype' => __('Kind'),
            'title' => __('Title'),
            'frequency' => __('How often'),
            'next_on' => __('Next date'),
            'status' => __('Status'),
            'cost' => __('Usual cost (USD)'),
            'notes' => __('Notes'),
        ]);

        $service = DB::transaction(function () use ($active, $locked): Service {
            $service = $this->service ?? new Service;

            if (! $locked) {
                $service->property_id = $this->for === 'property' ? (int) $this->property_id : null;
                $service->client_id = $this->for === 'client' ? (int) $this->client_id : null;
            }

            $service->fill([
                'subtype' => $this->subtype,
                'title' => $this->title === '' ? null : $this->title,
                'frequency' => $this->frequency,
                // A new one starts as planned.
                'status' => $this->service ? $this->status : ServiceStatus::Planned->value,
                'cost_cents' => $this->cost === '' ? null : Money::parse($this->cost),
                'notes' => $this->notes === '' ? null : $this->notes,
            ])->save();

            // Completed or cancelled: its date stays as it was.
            if ($active) {
                $service->planNext($this->next_on === '' ? null : $this->next_on);
            }

            $service->attachFiles($this->documents);

            return $service;
        });

        $this->redirectRoute('admin.services.show', $service, navigate: true);
    }

    public function delete(): void
    {
        abort_unless($this->service !== null, 404);
        $this->authorize('delete', $this->service);

        Flux::modal('delete-service')->close();

        DB::transaction(fn () => $this->service->delete());

        $this->redirectRoute('admin.services.index', navigate: true);
    }
}; ?>

@php
    $scheduled = ServiceFrequency::tryFrom($frequency)?->isScheduled() ?? false;
    $isActive = $service === null || (ServiceStatus::tryFrom($status)?->isActive() ?? true);
    $other = Options::find(OptionList::ServiceSubtype, $subtype)?->isOther() ?? false;
    $back = $service ? route('admin.services.show', $service) : route('admin.services.index');
    $heading = $service ? __('Edit service') : __('Add service');
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="$service ? $service->displayTitle() : __('Services')"
               :crumbs="[[__('Services'), route('admin.services.index')], ...($service ? [[$service->displayTitle(), $back]] : []), [$heading, null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$heading" />

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-picker wire:model.live="type" :label="__('Type')" :options="$this->types()->map->toPicker()" :add="['field' => 'type']" data-test="service-type" />
                <x-picker wire:model.live="subtype" :label="__('Kind')" :placeholder="__('Choose a kind')" :options="$this->subtypes()->map->toPicker()" :add="['field' => 'subtype']" data-test="service-subtype" />
            </div>

            <flux:input wire:model="title" :label="$other ? __('Title') : __('Title (optional)')" :placeholder="$other ? '' : __('e.g. Cleaning of the stairs')" maxlength="255" :required="$other" data-test="service-title" />

            @if ($this->placeLocked)
                <div class="rounded-[14px] bg-segment/60 px-3.5 py-3 dark:bg-[#262626]" data-test="service-place-locked">
                    <p class="text-[12.5px] text-muted">{{ __('For (service)') }}</p>
                    <x-service-place :service="$service" class="mt-0.5 block text-[14.5px] font-semibold" />
                </div>
            @else
                <x-segmented :legend="__('For (service)')" name="for" wire:model.live="for" :options="['property' => __('A property'), 'client' => __('A client')]" />

                @if ($for === 'client')
                    <div wire:key="for-client">
                        <x-picker wire:model="client_id" :label="__('Client')" :placeholder="__('Choose a client')" :description="__('For something that is not about one property, like an inheritance.')"
                                  :options="User::pickerItems($this->clients)" data-test="service-client" />
                    </div>
                @else
                    <div wire:key="for-property">
                        <x-picker wire:model="property_id" :label="__('Property')" :placeholder="__('Choose a property')" data-test="service-property"
                                  :options="$this->properties->map(fn ($property) => ['value' => $property->id, 'label' => MaintenanceRequest::placeLabel($property), 'detail' => $property->owner?->name])" />
                    </div>
                @endif
            @endif

            <div class="grid gap-5 sm:grid-cols-2">
                <x-picker wire:model.live="frequency" :label="__('How often')" data-test="service-frequency"
                          :options="array_map(fn (ServiceFrequency $case) => ['value' => $case->value, 'label' => $case->label()], ServiceFrequency::cases())" />

                @if ($isActive)
                    <flux:input wire:model="next_on" wire:key="next" type="date" dir="ltr" class="min-w-0" :required="$scheduled"
                                :label="$scheduled ? __('Next date') : __('Date (optional)')" data-test="service-next" />
                @endif

                @if ($service)
                    <x-picker wire:model.live="status" :label="__('Status')" data-test="service-status-field"
                              :options="array_map(fn (ServiceStatus $case) => ['value' => $case->value, 'label' => $case->label()], ServiceStatus::cases())" />
                @endif

                <flux:input wire:model="cost" :label="__('Usual cost (USD)')" inputmode="decimal" dir="ltr" placeholder="0.00" data-test="service-cost" />
            </div>

            <flux:textarea wire:model="notes" :label="__('Notes')" :description="__('Only admins see these notes.')" rows="3" />

            {{-- Afterwards its documents are on its own page. --}}
            @unless ($service)
                <x-document-field :documents="$documents" :label="__('Documents')" :hint="__('PDF or photos, :mb MB each at most. Only admins see them.', ['mb' => Attachment::MAX_KB / 1024])" :full="count($documents) >= Attachment::MAX_FILES" />
            @endunless

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" class="flex-1" wire:loading.attr="disabled" wire:target="save, pickedDocuments" data-test="save">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="$back">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($service)
            @can('delete', $service)
                <x-delete-action name="delete-service" :label="__('Delete service')" :heading="__('Delete this service?')"
                                 :text="__('Everything recorded for it and its documents are deleted. This cannot be undone.')" />
            @else
                <p class="text-center text-[13.5px] leading-relaxed text-balance text-muted" data-test="cannot-delete">{{ __('It was charged to the client, so it cannot be deleted. Set its status to cancelled instead.') }}</p>
            @endcan
        @endif
    </div>
</div>
