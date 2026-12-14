<?php

use App\Livewire\Concerns\PicksPhotos;
use App\Models\MaintenancePhoto;
use App\Models\MaintenanceRequest;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
| The "before" and "after" photos of a maintenance request: everyone who may see the request compares them;
| the admin and the building's concierge add them. Only the admin removes one that is already saved.
*/
new class extends Component {
    use PicksPhotos;

    #[Locked]
    public MaintenanceRequest $maintenanceRequest;

    /** Ids of saved photos the admin removes on Save. */
    public array $removed = [];

    public function mount(): void
    {
        $this->authorize('view', $this->maintenanceRequest);
    }

    protected function photoKinds(): array
    {
        return MaintenancePhoto::WORK_KINDS;
    }

    protected function savedPhotoCount(string $kind): int
    {
        return $this->photos->where('kind', $kind)->whereNotIn('id', $this->removed)->count();
    }

    #[Computed]
    public function photos()
    {
        return $this->maintenanceRequest->photos()->whereIn('kind', MaintenancePhoto::WORK_KINDS)->get();
    }

    public function removePhoto(int $id): void
    {
        $this->authorize('update', $this->maintenanceRequest);

        $this->removed[] = $id;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->authorize('addWorkPhotos', $this->maintenanceRequest);

        if ($this->removed !== []) {
            $this->authorize('update', $this->maintenanceRequest);
        }

        $this->validate(...$this->photoValidation());

        DB::transaction(function (): void {
            $gone = $this->photos->whereIn('id', $this->removed);
            $gone->each->delete();
            DB::afterCommit(fn () => Storage::disk(MaintenancePhoto::DISK)->delete($gone->pluck('path')->all()));

            foreach ($this->photoKinds() as $kind) {
                $this->maintenanceRequest->addPhotos($kind, $this->uploads[$kind] ?? []);
            }
        });

        $this->removed = [];
        $this->mountPicksPhotos();
        unset($this->photos);

        Flux::toast(variant: 'success', text: __('Photos saved.'));
    }
}; ?>

@php
    $before = $this->photos->where('kind', 'before')->values();
    $after = $this->photos->where('kind', 'after')->values();
    $canAdd = auth()->user()->can('addWorkPhotos', $maintenanceRequest);
    $canRemove = auth()->user()->can('update', $maintenanceRequest);
    $pending = $removed !== [] || \Illuminate\Support\Arr::flatten($uploads) !== [];
@endphp

<section @class(['flex flex-col gap-3', 'hidden' => ! $canAdd && $this->photos->isEmpty()]) aria-labelledby="before-after" data-test="work-photos">
    <h2 id="before-after" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Before and after') }}</h2>

    {{-- Compared in pairs; a photo without a partner is shown on its own. --}}
    @for ($i = 0; $i < max($before->count(), $after->count()); $i++)
        <div wire:key="pair-{{ $before->get($i)?->id }}-{{ $after->get($i)?->id }}" @class(['sm:max-w-[calc(50%-6px)]' => ! ($before->get($i) && $after->get($i))])>
            <x-before-after :before="$before->get($i)" :after="$after->get($i)" />
        </div>
    @endfor

    @if ($canAdd)
        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline" data-test="work-photos-form">
            <p class="text-[13px] leading-relaxed text-muted">{{ __('Add “before” photos when work starts and “after” photos when it is done. They are compared in pairs, in order.') }}</p>

            <div class="grid gap-5 sm:grid-cols-2">
                @foreach (['before' => __('Before'), 'after' => __('After')] as $kind => $label)
                    @php($staying = $this->photos->where('kind', $kind)->whereNotIn('id', $removed))
                    <x-photo-field :kind="$kind" :label="$label" :uploads="$uploads[$kind]" :saved="$canRemove ? $staying : collect()"
                                   :full="$staying->count() + count($uploads[$kind]) >= MaintenanceRequest::MAX_PHOTOS" />
                @endforeach
            </div>

            @if ($pending)
                <x-button type="submit" icon="check" class="w-full" wire:loading.attr="disabled" wire:target="picked.before, picked.after" data-test="save-photos">{{ __('Save photos') }}</x-button>
            @endif
        </form>
    @endif
</section>
