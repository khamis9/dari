<?php

use App\Models\Announcement;
use App\Models\Property;
use App\Support\Portfolio;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| A building contact's home. A concierge (or a client the company appointed responsible): the buildings they are
| a contact for. An owners' union responsible, client or not: their portfolio. Both with those buildings'
| announcements. Money shows only in a portfolio, for the buildings whose accounts the admin opened to them.
*/
new #[Title('My buildings')] class extends Component {
    /** An owners' union responsible's buildings; null for the other contacts. */
    #[Computed]
    public function portfolio(): ?Portfolio
    {
        $portfolio = Portfolio::of(Auth::user());

        return $portfolio->buildings->isNotEmpty() || Auth::user()->isUnionResponsible() ? $portfolio : null;
    }

    #[Computed]
    public function buildings()
    {
        if ($this->portfolio !== null) {
            return $this->portfolio->buildings;
        }

        return Property::query()->contactFor(Auth::user())->orderBy('name')->get();
    }

    #[Computed]
    public function announcements()
    {
        return Announcement::query()
            ->whereIn('property_id', $this->buildings->modelKeys())
            ->with('property:id,name')
            ->orderByDesc('announcement_date')->orderByDesc('id')
            ->limit(10)
            ->get();
    }
}; ?>

<div class="flex flex-col gap-[22px] leading-[normal] lg:gap-6">
    @if (auth()->user()->isClient())
        {{-- Their home is their own account. --}}
        <x-breadcrumbs :items="[[__('Home'), route('client.home')], [__('My buildings'), null]]" class="max-lg:hidden" />
        <a href="{{ route('client.home') }}" wire:navigate class="-ms-2 flex h-11 w-fit items-center gap-0.5 rounded-xl px-2 text-[14px] font-semibold lg:hidden" data-test="back-link"><x-icon name="back" :size="22" />{{ __('My properties') }}</a>
    @endif
    <x-greeting :name="auth()->user()->name" class="lg:hidden" />
    <x-greeting :name="auth()->user()->name" desktop class="max-lg:hidden" />

    <section class="flex flex-col gap-3" aria-labelledby="my-buildings">
        <h2 id="my-buildings" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('My buildings') }}</h2>

        @if ($this->portfolio)
            <x-portfolio :portfolio="$this->portfolio" />
        @elseif ($this->buildings->isEmpty())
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
                                {{ $building->concierge_id === auth()->id() ? __('Building keeper') : __('Building responsible, appointed by the company') }}
                            </p>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    {{-- A client has it on their own home. --}}
    @unless (auth()->user()->isClient())
        <x-push-prompt />
    @endunless

    <section class="flex flex-col gap-3" aria-labelledby="announcements">
        <div class="flex items-center gap-2">
            <x-icon name="megaphone" :size="20" />
            <h2 id="announcements" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Announcements') }}</h2>
        </div>

        @include('partials.contact-announcements', ['announcements' => $this->announcements, 'showBuilding' => $this->buildings->count() > 1])
    </section>
</div>
