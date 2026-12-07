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

<section class="mx-auto w-full max-w-xl space-y-6">
    <flux:button variant="subtle" icon="chevron-left" class="-ms-3 rtl:[&_svg]:-scale-x-100" :href="route('owner.home')" wire:navigate>
        {{ __('My apartments') }}
    </flux:button>

    <article class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <div class="space-y-1">
            <flux:heading size="xl" level="1" class="leading-tight wrap-anywhere"><bdi>{{ $announcement->title }}</bdi></flux:heading>
            <flux:text class="wrap-anywhere">
                {{ $announcement->announcement_date->translatedFormat('j M Y') }} · <bdi>{{ $announcement->building->name }}</bdi>
            </flux:text>
        </div>

        <div class="whitespace-pre-line wrap-anywhere" dir="auto">{{ $announcement->body }}</div>
    </article>
</section>
