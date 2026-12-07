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

    <article class="surface-card space-y-4 p-5">
        <div class="flex items-start gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700 dark:bg-amber-400/15 dark:text-amber-300" aria-hidden="true">
                <flux:icon.megaphone variant="mini" class="size-5" />
            </span>
            <div class="min-w-0 flex-1 space-y-1">
                <flux:heading size="xl" level="1" class="text-2xl! leading-tight font-semibold wrap-anywhere"><bdi>{{ $announcement->title }}</bdi></flux:heading>
                <flux:text class="wrap-anywhere">
                    {{ $announcement->announcement_date->translatedFormat('j M Y') }} · <bdi>{{ $announcement->building->name }}</bdi>
                </flux:text>
            </div>
        </div>

        <div class="max-w-prose text-[1.0625rem] leading-relaxed whitespace-pre-line wrap-anywhere" dir="auto">{{ $announcement->body }}</div>
    </article>
</section>
