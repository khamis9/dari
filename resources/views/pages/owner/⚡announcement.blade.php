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

<section class="mx-auto w-full max-w-2xl space-y-6">
    <x-page-header :breadcrumbs="[[__('My apartments'), route('owner.home')], [$announcement->title, null]]">
        <x-slot:title><bdi>{{ $announcement->title }}</bdi></x-slot:title>
        <x-slot:description>
            {{ $announcement->announcement_date->translatedFormat('j M Y') }} · <bdi>{{ $announcement->building->name }}</bdi>
        </x-slot:description>
    </x-page-header>

    <article class="surface-card p-5 sm:p-6">
        <div class="max-w-prose text-base leading-relaxed whitespace-pre-line text-foreground wrap-anywhere" dir="auto">{{ $announcement->body }}</div>
    </article>
</section>
