{{--
    A column header of x-data-table. With $key it sorts by that column (an arrow shows the order).
    $sorted: for a table sorted on the server (Livewire: the clients list), 'asc' / 'desc' / null, and the
    click calls wire:click="sortBy('key')" instead.
--}}
@props(['key' => null, 'end' => false, 'server' => false, 'sorted' => null])

<th scope="col"
    @if ($key && ! $server) x-bind:aria-sort="ariaSort(@js($key))" aria-sort="none" @endif
    @if ($key && $server) aria-sort="{{ match ($sorted) { 'asc' => 'ascending', 'desc' => 'descending', default => 'none' } }}" @endif
    {{ $attributes->class(['font-semibold whitespace-nowrap', 'text-end' => $end, 'text-start' => ! $end]) }}>
    @if ($key)
        <button type="button"
                @if ($server) wire:click="sortBy(@js($key))" @else x-on:click="sortBy(@js($key))" @endif
                @class(['group -mx-1.5 inline-flex h-8 items-center gap-1 rounded-lg px-1.5 transition-colors hover:bg-fg/5 hover:text-fg', 'flex-row-reverse' => $end])>
            <span>{{ $slot }}</span>
            @if ($server)
                <x-icon :name="match ($sorted) { 'asc' => 'sort-up', 'desc' => 'sort-down', default => 'sort' }" :size="14" :stroke="2.4"
                        @class(['text-fg' => $sorted, 'opacity-0 group-hover:opacity-60' => ! $sorted]) />
            @else
                <x-icon name="sort-up" :size="14" :stroke="2.4" class="text-fg" x-show="sortKey === {{ Js::from($key) }} && sortDir === 'asc'" x-cloak />
                <x-icon name="sort-down" :size="14" :stroke="2.4" class="text-fg" x-show="sortKey === {{ Js::from($key) }} && sortDir === 'desc'" x-cloak />
                <x-icon name="sort" :size="14" :stroke="2.4" class="opacity-0 group-hover:opacity-60" x-show="sortKey !== {{ Js::from($key) }}" />
            @endif
        </button>
    @else
        {{ $slot }}
    @endif
</th>
