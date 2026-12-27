{{--
    A property's details as label / value rows: type, region, exact location, cadastral number and,
    outside buildings, floor and area. A unit shows its building's region,
    neighborhood, location and cadastral area.
    Empty values are left out; a building or standalone property without a region says so.
--}}
@php
    $region = $property->effectiveRegion();
    $rows = array_filter([
        __('Type') => $property->type->label(),
        __('Region') => $region?->label() ?? ($property->isUnit() ? null : __('Not set')),
        __('Neighborhood') => $property->effectiveNeighborhood()?->label(),
        __('Exact location') => $property->effectiveLocation(),
        __('Cadastral area') => $property->effectiveCadastralArea()?->label(),
        __('Cadastral number') => $property->cadastralNumber(),
        __('Floor') => $property->isBuilding() || $property->floor === null ? null : (string) $property->floor,
        __('Area') => $property->isBuilding() || $property->area === null ? null : \App\Models\Property::displayArea($property->area).' m²',
    ], fn ($value) => $value !== null && $value !== '');
@endphp

<section class="rounded-2xl bg-surface px-4 py-1 shadow-hairline lg:px-[18px]" aria-label="{{ __('Details') }}" data-test="property-details">
    <dl class="divide-y divide-line">
        @foreach ($rows as $label => $value)
            <div class="flex min-h-11 items-center justify-between gap-4 py-2.5">
                <dt class="shrink-0 text-[13.5px] text-muted">{{ $label }}</dt>
                <dd @class(['min-w-0 text-end text-[14px] font-semibold wrap-anywhere', 'text-owes' => $value === __('Not set')])><bdi>{{ $value }}</bdi></dd>
            </div>
        @endforeach
    </dl>
</section>
