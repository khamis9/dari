<?php

use App\Enums\MaintenancePriority;
use App\Enums\OptionList;
use App\Livewire\Concerns\PicksPhotos;
use App\Models\MaintenanceRequest;
use App\Notifications\Admin\NewMaintenanceRequest;
use App\Models\Property;
use App\Support\Options;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New request')] class extends Component {
    use PicksPhotos;

    public string $property_id = '';
    public string $category = '';
    public string $priority = 'normal';
    public string $description = '';

    public function mount(): void
    {
        $this->authorize('create', MaintenanceRequest::class);

        // Nothing to choose when there is only one.
        if ($this->properties->count() === 1) {
            $this->property_id = (string) $this->properties->first()->id;
        }

        // Opened from a building's page (?property=): that one is already chosen, when they may ask for it.
        $asked = (int) request()->query('property');
        if ($this->properties->contains('id', $asked)) {
            $this->property_id = (string) $asked;
        }
    }

    protected function photoKinds(): array
    {
        return ['request'];
    }

    /** Where this person may ask for maintenance: each building (its common areas), then its units. */
    #[Computed]
    public function properties()
    {
        $order = fn (Property $p): array => [$p->building?->name ?? $p->name, $p->isUnit(), $p->floor, $p->name];

        return Property::query()->reportableBy(Auth::user())
            ->with('building:id,name')
            ->get(['id', 'type', 'building_id', 'name', 'floor'])
            ->sort(fn (Property $a, Property $b): int => $order($a) <=> $order($b))
            ->values();
    }

    /** The ones admins offer (Settings > Options). */
    #[Computed]
    public function categories()
    {
        return Options::visible(OptionList::MaintenanceCategory);
    }

    public function save(): void
    {
        $this->authorize('create', MaintenanceRequest::class);

        $this->description = trim($this->description);
        [$rules, $messages, $names] = $this->photoValidation();

        $this->validate([
            'property_id' => ['required', Rule::in($this->properties->modelKeys())],
            'category' => ['required', Rule::in($this->categories->pluck('value'))],
            'priority' => ['required', Rule::enum(MaintenancePriority::class)],
            'description' => ['required', 'string', 'max:2000'],
            ...$rules,
        ], [
            'property_id.required' => __('Choose a property.'),
            'category.required' => __('Choose a category.'),
            ...$messages,
        ], [
            'property_id' => __('Property'),
            'category' => __('Category'),
            'priority' => __('Priority'),
            'description' => __('Description'),
            ...$names,
        ]);

        $request = DB::transaction(function (): MaintenanceRequest {
            $request = MaintenanceRequest::create([
                'property_id' => (int) $this->property_id,
                'requester_id' => Auth::id(),
                'category' => $this->category,
                'priority' => $this->priority,
                'description' => $this->description,
            ]);
            $request->addPhotos('request', $this->uploads['request'] ?? []);

            return $request;
        });

        NewMaintenanceRequest::sendFor($request);

        $this->redirectRoute('maintenance.show', $request, navigate: true);
    }
}; ?>

@php($count = count($uploads['request']))

<div class="leading-[normal]">
    <x-top-bar :back="route('maintenance.index')" :label="__('Maintenance')"
               :crumbs="[[__('Maintenance'), route('maintenance.index')], [__('New request'), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="__('New request')" />

        @if ($this->properties->isEmpty())
            <x-empty-state icon="wrench">{{ __('No property is linked to your account at the moment.') }}</x-empty-state>
        @else
            <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
                @if ($this->properties->count() === 1)
                    <div class="flex min-h-11 items-center justify-between gap-4 rounded-[16px] bg-segment/60 px-4 py-2">
                        <span class="text-[13.5px] text-muted">{{ __('Property') }}</span>
                        <span class="text-end text-[14px] font-semibold"><bdi>{{ MaintenanceRequest::placeLabel($this->properties->first()) }}</bdi></span>
                    </div>
                @else
                    <x-picker wire:model="property_id" :label="__('Property')" :placeholder="__('Choose a property')" data-test="request-property"
                              :options="$this->properties->map(fn ($property) => ['value' => $property->id, 'label' => MaintenanceRequest::placeLabel($property)])" />
                @endif

                {{-- Buttons while there are a few; admins can add more. --}}
                @if ($this->categories->count() <= 6)
                    <x-segmented wire:model="category" name="category" :legend="__('Category')" columns="grid-cols-2 sm:grid-cols-4"
                                 :options="$this->categories->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()"
                                 :icons="$this->categories->mapWithKeys(fn ($c) => [$c->value => $c->icon()])->all()" />
                @else
                    <x-picker wire:model="category" :label="__('Category')" :placeholder="__('Choose a category')" data-test="category" :options="$this->categories->map->toPicker()" />
                @endif

                <flux:textarea wire:model="description" :label="__('Description')" :placeholder="__('What is wrong, and where exactly?')" rows="5" required />

                <x-segmented wire:model="priority" name="priority" :legend="__('Priority')" columns="grid-cols-3"
                             :options="collect(MaintenancePriority::cases())->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all()" />

                <div class="flex flex-col gap-3 border-t border-line pt-5">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="text-[16px] font-bold">{{ __('Photos') }}</h2>
                        <p class="text-[13px] text-muted">{{ __(':count of :max', ['count' => $count, 'max' => MaintenanceRequest::MAX_PHOTOS]) }}</p>
                    </div>
                    <x-photo-field kind="request" :label="__('Photos')" hide-label :saved="collect()" :uploads="$uploads['request']" :full="$count >= MaintenanceRequest::MAX_PHOTOS" />
                </div>

                <div class="flex items-center gap-2 pt-1">
                    <x-button type="submit" class="flex-1" wire:loading.attr="disabled" wire:target="picked.request, save" data-test="send-request">{{ __('Send request') }}</x-button>
                    <x-button variant="link" :href="route('maintenance.index')">{{ __('Cancel') }}</x-button>
                </div>
            </form>
        @endif
    </div>
</div>
