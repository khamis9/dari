{{--
    The admin's list of announcements (building page, client page): each opens its edit form.
    Phones: a list card. Desktop: a table with search and sorting; $query / $card as in x-data-table
    (the building page filters it from its own search box, inside its card).
--}}
@props(['announcements', 'query' => null, 'card' => true])

@if ($announcements->isEmpty())
    <x-empty-state icon="megaphone" @class(['lg:rounded-none lg:shadow-none' => ! $card])>{{ __('Nothing here yet.') }}</x-empty-state>
@else
    <x-data-table sort="date" dir="desc" :query="$query" :card="$card" :search="$query ? null : __('Search announcements')" :label="__('Announcements')" class="max-lg:hidden">
        <x-slot:head>
            <x-th key="date">{{ __('Date') }}</x-th>
            <x-th key="title">{{ __('Title') }}</x-th>
            <x-th>{{ __('Message') }}</x-th>
            <x-th key="photos" end>{{ __('Photos (count)') }}</x-th>
        </x-slot:head>
        @foreach ($announcements as $announcement)
            <x-tr wire:key="announcement-row-{{ $announcement->id }}" :href="route('admin.announcements.edit', $announcement)"
                  :search="implode(' ', [$announcement->title, $announcement->body, $announcement->announcement_date->translatedFormat('j M Y')])"
                  :sort="['date' => $announcement->announcement_date->toDateString().'-'.str_pad((string) $announcement->id, 10, '0', STR_PAD_LEFT), 'title' => $announcement->title, 'photos' => $announcement->photos_count ?? null]">
                <td class="whitespace-nowrap text-muted">{{ $announcement->announcement_date->translatedFormat('j M Y') }}</td>
                <td class="font-semibold">
                    <span class="flex items-center gap-2">
                        <a href="{{ route('admin.announcements.edit', $announcement) }}" wire:navigate class="min-w-0 rounded-md hover:underline"><bdi>{{ $announcement->title }}</bdi></a>
                        @if ($announcement->isNew())
                            <x-new-chip />
                        @endif
                    </span>
                </td>
                <td @class(['truncate text-fg-2', $card ? 'max-w-[8rem] 2xl:max-w-[20rem]' : 'max-w-[28rem]']) dir="auto">{{ $announcement->body }}</td>
                <td class="text-end font-latin text-fg-2">{{ $announcement->photos_count ?? '' }}</td>
            </x-tr>
        @endforeach
    </x-data-table>

    <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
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
