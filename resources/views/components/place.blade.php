{{--
    A property's name in running text: "Sahat Residence · Apartment 3B". The building's name and the unit
    number are each isolated (bdi), so Arabic text never shows "3B" as "B3" or reorders the parts.
    $common: a whole building means its common areas (maintenance).
--}}
@props(['property', 'common' => false])
@php
    $isolated = fn (string $text): string => '<bdi>'.e($text).'</bdi>';
    $html = match (true) {
        $common && $property->isBuilding() => $isolated($property->name).' · '.e(__('Common areas')),
        $property->isUnit() => $isolated($property->building->name).' · '.str_replace("\x1A", $isolated($property->name),
            e($property->type === \App\Enums\PropertyType::Commercial ? __('Commercial unit :name', ['name' => "\x1A"]) : __('Apartment :name', ['name' => "\x1A"]))),
        default => $isolated($property->name),
    };
@endphp
<span {{ $attributes }}>{!! $html !!}</span>
