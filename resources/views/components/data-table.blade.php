{{--
    A desktop table (lg and up; phones keep their list cards): sortable column headers (x-th), rows
    (x-tr) that open their page, and search as you type. Search and sort run in the browser (resources/js/tables.js).

    $sort / $dir: the column it starts sorted by. $search: the search box's placeholder (no box without it).
    $query: an Alpine expression from an outer scope to filter by instead of its own box (the building page's tabs share one header).
    $kind: an Alpine expression naming the kind of rows to show (rows carry data-kind), e.g. the history's Charges / Payments.
    $card: drawn as its own list card; false when it sits inside one.
--}}
@props(['sort' => null, 'dir' => 'asc', 'search' => null, 'query' => null, 'kind' => null, 'card' => true, 'label' => null])

<div x-data="dataTable(@js($sort), @js($dir))" x-effect="filter({{ $query ?? 'query' }}, {{ $kind ?? 'null' }})"
     {{ $attributes->class(['leading-[normal]', 'overflow-hidden rounded-[20px] bg-surface shadow-hairline' => $card]) }}>
    @if (($query === null && $search) || isset($toolbar))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-[18px] py-3.5">
            @if ($query === null && $search)
                <x-search-input x-model="query" :placeholder="$search" class="w-[300px] max-w-full" />
            @endif
            {{ $toolbar ?? '' }}
        </div>
    @endif

    <table class="data-table w-full border-collapse text-[14px]" @if ($label) aria-label="{{ $label }}" @endif>
        <thead>
            <tr class="bg-thead text-[12.5px] text-muted">{{ $head }}</tr>
        </thead>
        <tbody x-ref="body" x-on:click="open($event)">
            {{ $slot }}
            <tr data-empty x-show="shown === 0" style="display: none">
                <td colspan="20" class="py-9! text-center text-muted">{{ __('No results.') }}</td>
            </tr>
        </tbody>
    </table>
</div>
