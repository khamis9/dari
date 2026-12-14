{{-- How far a maintenance request is: its status, "Step 3 of 6", and six bars filled up to it. --}}
@props(['status'])

@php($steps = \App\Enums\MaintenanceStatus::cases())

<div {{ $attributes->class('flex flex-col gap-3') }} data-test="maintenance-steps">
    <div class="flex items-center justify-between gap-3">
        <x-maintenance-chip :status="$status" />
        <p class="text-[12.5px] text-muted">{{ __('Step :step of :total', ['step' => $status->step(), 'total' => count($steps)]) }}</p>
    </div>
    <ol class="grid grid-cols-6 gap-1.5" aria-hidden="true">
        @foreach ($steps as $step)
            <li @class(['h-1.5 rounded-full', 'bg-gold' => $step->step() <= $status->step(), 'bg-segment dark:bg-[#262626]' => $step->step() > $status->step()])></li>
        @endforeach
    </ol>
</div>
