{{-- The admin's list of announcements (building page, owner page): each opens its edit form. --}}
@props(['announcements'])

@if ($announcements->isEmpty())
    <x-empty-state icon="megaphone">{{ __('Nothing here yet.') }}</x-empty-state>
@else
    <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
        @foreach ($announcements as $announcement)
            <li wire:key="announcement-{{ $announcement->id }}">
                <a href="{{ route('admin.announcements.edit', $announcement) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-segment text-fg" aria-hidden="true">
                        <x-icon name="megaphone" :size="18" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $announcement->title }}</bdi></p>
                        <p class="mt-0.5 text-[12.5px] text-muted">{{ $announcement->announcement_date->translatedFormat('j M Y') }}</p>
                    </div>
                    @if ($announcement->isNew())
                        <x-new-chip />
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
@endif
