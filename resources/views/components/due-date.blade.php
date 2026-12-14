{{-- The date something is due, red with a warning icon once it has passed (never colour alone). --}}
@props(['date', 'overdue' => false, 'due' => false])

@if ($date === null)
    <span {{ $attributes->class('text-muted') }}>{{ __('No date') }}</span>
@else
    <span {{ $attributes->class(['inline-flex items-center gap-1 whitespace-nowrap', 'font-bold text-owes' => $overdue, 'font-semibold' => $due && ! $overdue]) }}
          data-due="{{ $overdue ? 'overdue' : ($due ? 'soon' : 'later') }}">
        @if ($overdue)<x-icon name="alert" :size="14" :stroke="2.2" /><span class="sr-only">{{ __('Overdue') }}</span>@endif
        {{ $date->translatedFormat('j M Y') }}
    </span>
@endif
