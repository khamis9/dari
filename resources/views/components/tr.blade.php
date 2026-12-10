{{--
    A row of x-data-table. $search: the text search matches (names, unit, phone...). $sort: column key => value
    (numbers sort as numbers). $href: the page a click on the row opens (its main cell should also hold a real link);
    $navigate false: a full page load instead of wire:navigate (a link that redirects).
--}}
@props(['href' => null, 'search' => '', 'sort' => [], 'navigate' => true])

<tr data-sort="{{ json_encode((object) $sort, JSON_UNESCAPED_UNICODE) }}" data-search="{{ $search }}"
    @if ($href) data-href="{{ $href }}" @endif
    @if ($href && ! $navigate) data-reload @endif
    {{ $attributes->class(['border-t border-line', 'cursor-pointer transition-colors hover:bg-fg/[.03]' => $href]) }}>
    {{ $slot }}
</tr>
