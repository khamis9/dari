{{-- Who or what a service is for: its property (isolated for Arabic, see x-place), or the client's name. --}}
@props(['service'])

@if ($service->property_id !== null)
    <x-place :property="$service->property" common {{ $attributes }} />
@else
    <span {{ $attributes }}><bdi>{{ $service->client?->name }}</bdi></span>
@endif
