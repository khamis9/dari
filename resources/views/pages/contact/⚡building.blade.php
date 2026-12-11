<?php

use App\Models\Property;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| A building as its contacts see it (concierge, representative): its photo, where it is and its
| announcements. No units, no clients, no amounts.
*/
new #[Title('Building')] class extends Component {
    public Property $building;

    public function mount(): void
    {
        $this->authorize('viewAsContact', $this->building);
    }

    #[Computed]
    public function announcements()
    {
        return $this->building->announcements()->orderByDesc('announcement_date')->orderByDesc('id')->get();
    }
}; ?>

@php($back = auth()->user()->isClient() ? route('client.home') : route('contact.home'))

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="__('Home')" :crumbs="[[__('Home'), $back], [$building->name, null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <section class="relative h-[200px] overflow-hidden rounded-[22px] lg:h-[250px]">
            <x-property-photo :property="$building" variant="hero" class="absolute inset-0 size-full" />
            <div class="absolute inset-0 bg-[linear-gradient(180deg,rgba(17,17,17,0)_35%,rgba(17,17,17,0.85)_100%)]"></div>
            <div class="absolute inset-x-[18px] bottom-4 text-[#FFFFFF]">
                <h1 class="text-[26px] leading-[1.15] font-extrabold wrap-anywhere ltr:tracking-[-0.6px] rtl:font-bold rtl:leading-[1.3]" dir="auto">{{ $building->name }}</h1>
                @if ($building->region || $building->location)
                    <p class="mt-1 flex items-center gap-[5px] text-[13.5px] text-[#F7EFDB]">
                        <x-icon name="pin" :size="14" />
                        <span class="min-w-0 truncate"><bdi>{{ collect([$building->region?->label(), $building->location])->filter()->implode(' · ') }}</bdi></span>
                    </p>
                @endif
            </div>
        </section>

        <p class="text-[13.5px] text-muted" data-test="contact-role">
            {{ $building->concierge_id === auth()->id() ? __('You are the concierge of this building.') : __('You are the representative of this building.') }}
        </p>

        <section class="flex flex-col gap-3" aria-labelledby="announcements">
            <div class="flex items-center gap-2">
                <x-icon name="megaphone" :size="20" />
                <h2 id="announcements" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Announcements') }}</h2>
            </div>

            @include('partials.contact-announcements', ['announcements' => $this->announcements, 'showBuilding' => false])
        </section>
    </div>
</div>
