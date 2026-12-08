<?php

use App\Models\Announcement;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Announcement')] class extends Component {
    public Announcement $announcement;

    public function mount(Announcement $announcement): void
    {
        // Only announcements of buildings where this owner has an apartment.
        abort_unless(Auth::user()->apartments()->where('building_id', $announcement->building_id)->exists(), 404);

        $this->announcement = $announcement->load('building:id,name');
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('owner.home')" :title="__('Announcement')" />

    <article class="flex flex-col gap-[18px] pt-1">
        <header class="flex items-center gap-3.5">
            <span class="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-yellow-tint text-yellow-text" aria-hidden="true">
                <x-icon name="megaphone" :size="26" :stroke="1.8" />
            </span>
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $announcement->title }}</bdi></h1>
                <p class="mt-[3px] text-[13.5px] text-muted">{{ $announcement->announcement_date->translatedFormat('j F Y') }} · <bdi>{{ $announcement->building->name }}</bdi></p>
            </div>
        </header>

        <div class="rounded-[22px] bg-surface p-5 shadow-hairline">
            <p class="max-w-prose text-[15px] leading-[1.7] whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $announcement->body }}</p>
        </div>
    </article>
</div>
