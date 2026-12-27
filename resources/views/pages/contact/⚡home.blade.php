<?php

use App\Models\Announcement;
use App\Models\Property;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| A building contact's home (a concierge; a representative opens it from their client home): the
| buildings they are a contact for, and those buildings' announcements. Never anyone's money.
*/
new #[Title('My buildings')] class extends Component {
    #[Computed]
    public function buildings()
    {
        return Property::query()->contactFor(Auth::user())->orderBy('name')->get();
    }

    #[Computed]
    public function announcements()
    {
        return Announcement::query()
            ->forContact(Auth::user())
            ->with('property:id,name')
            ->orderByDesc('announcement_date')->orderByDesc('id')
            ->limit(10)
            ->get();
    }
}; ?>

<div class="flex flex-col gap-[22px] leading-[normal] lg:gap-6">
    <x-greeting :name="auth()->user()->name" class="lg:hidden" />
    <x-greeting :name="auth()->user()->name" desktop class="max-lg:hidden" />

    <section class="flex flex-col gap-3" aria-labelledby="my-buildings">
        <h2 id="my-buildings" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('My buildings') }}</h2>

        @if ($this->buildings->isEmpty())
            <x-empty-state icon="buildings">{{ __('You are not a contact of any building at the moment.') }}</x-empty-state>
        @else
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-3 lg:gap-4 xl:grid-cols-4">
                @foreach ($this->buildings as $building)
                    <a href="{{ route('contact.buildings.show', $building) }}" wire:navigate wire:key="building-{{ $building->id }}" data-test="contact-building"
                       class="pressable flex min-w-0 flex-col overflow-hidden rounded-[18px] bg-surface shadow-card">
                        <x-property-photo :property="$building" class="aspect-square w-full lg:aspect-auto lg:h-[150px]" />
                        <div class="px-3 pt-3 pb-3.5 lg:px-4">
                            <p class="line-clamp-2 text-[15px] leading-[1.25] font-bold wrap-anywhere" dir="auto">{{ $building->name }}</p>
                            <p class="mt-0.5 text-[12.5px] text-muted">
                                {{ $building->concierge_id === auth()->id() ? __('Building keeper') : __('Building representative') }}
                            </p>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    {{-- A representative has it on their client home. --}}
    @if (auth()->user()->isConcierge())
        <x-push-prompt />
    @endif

    <section class="flex flex-col gap-3" aria-labelledby="announcements">
        <div class="flex items-center gap-2">
            <x-icon name="megaphone" :size="20" />
            <h2 id="announcements" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Announcements') }}</h2>
        </div>

        @include('partials.contact-announcements', ['announcements' => $this->announcements, 'showBuilding' => $this->buildings->count() > 1])
    </section>
</div>
