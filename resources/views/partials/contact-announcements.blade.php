{{-- A building contact's announcements: one card each, the newest first, opening the announcement. --}}
@if ($announcements->isEmpty())
    <x-empty-state icon="megaphone">{{ __('Nothing here yet.') }}</x-empty-state>
@else
    <div class="grid gap-3 lg:grid-cols-2">
        @foreach ($announcements as $announcement)
            <a href="{{ route('contact.announcements.show', [$announcement->property_id, $announcement]) }}" wire:navigate wire:key="announcement-{{ $announcement->id }}"
               class="pressable flex flex-col gap-1.5 rounded-[18px] bg-surface p-4 shadow-hairline" data-test="contact-announcement">
                <div class="flex items-center justify-between gap-2.5">
                    <p class="min-w-0 text-[15.5px] font-bold wrap-anywhere"><bdi>{{ $announcement->title }}</bdi></p>
                    @if ($announcement->isNew())
                        <x-new-chip />
                    @endif
                </div>
                <p class="line-clamp-3 text-[14px] leading-[1.6] text-fg-2 wrap-anywhere" dir="auto">{{ $announcement->body }}</p>
                <p class="mt-0.5 text-[12.5px] text-muted">
                    {{ $announcement->announcement_date->translatedFormat('j F Y') }}@if ($showBuilding) · <bdi>{{ $announcement->property->name }}</bdi>@endif
                </p>
            </a>
        @endforeach
    </div>
@endif
