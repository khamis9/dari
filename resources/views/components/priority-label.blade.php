{{-- A maintenance request's priority: urgent in red with a warning icon, the others plain text. --}}
@props(['priority'])

@if ($priority === \App\Enums\MaintenancePriority::Urgent)
    <span {{ $attributes->class('inline-flex items-center gap-1 font-semibold whitespace-nowrap text-owes') }}><x-icon name="alert" :size="13" :stroke="2.4" />{{ $priority->label() }}</span>
@else
    <span {{ $attributes->class('whitespace-nowrap') }}>{{ $priority->label() }}</span>
@endif
