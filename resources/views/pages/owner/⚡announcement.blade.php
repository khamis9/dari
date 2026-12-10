<?php

use App\Models\Announcement;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Announcement')] class extends Component {
    public Announcement $announcement;

    public function mount(Announcement $announcement): void
    {
        // Only their buildings' announcements and their personal ones (404 otherwise).
        $this->authorize('view', $announcement);

        $this->announcement = $announcement->load('building:id,name', 'photos');
    }
}; ?>

@php
    $photos = $announcement->photos->groupBy('kind');
    $gallery = $photos->get('gallery', collect());
    $before = $photos->get('before', collect())->values();
    $after = $photos->get('after', collect())->values();
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('owner.home')" :title="__('Announcement')"
               :crumbs="[[__('Home'), route('owner.home')], [$announcement->title, null]]" />

    <article class="flex flex-col gap-[18px] pt-1">
        <header class="flex items-center gap-3.5">
            <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                <x-icon name="megaphone" :size="26" :stroke="1.8" />
            </span>
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $announcement->title }}</bdi></h1>
                <p class="mt-[3px] text-[13.5px] text-muted">{{ $announcement->announcement_date->translatedFormat('j F Y') }} · @if ($announcement->isPersonal()){{ __('Just for you') }}@else<bdi>{{ $announcement->building->name }}</bdi>@endif</p>
            </div>
        </header>

        @if ($gallery->isNotEmpty())
            <x-photo-gallery :photos="$gallery" />
        @endif

        <div class="rounded-[22px] bg-surface p-5 shadow-hairline">
            <p class="max-w-prose text-[15px] leading-[1.7] whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $announcement->body }}</p>
        </div>

        {{-- Before and after are compared in pairs; a photo without a partner is shown on its own. --}}
        @if ($before->isNotEmpty() || $after->isNotEmpty())
            <section class="flex flex-col gap-3" aria-labelledby="before-after">
                <h2 id="before-after" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Before and after') }}</h2>
                @for ($i = 0; $i < max($before->count(), $after->count()); $i++)
                    <x-before-after :before="$before->get($i)" :after="$after->get($i)" />
                @endfor
            </section>
        @endif
    </article>
</div>
