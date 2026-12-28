{{-- A maintenance request in the lists of those who send them: what, where, how far it is. Never its cost. --}}
@props(['request'])

<a href="{{ route('maintenance.show', $request) }}" wire:navigate data-test="request-card"
   {{ $attributes->class('pressable flex min-w-0 items-start gap-3 rounded-[18px] bg-surface p-4 shadow-hairline') }}>
    <span class="flex size-11 shrink-0 items-center justify-center rounded-[13px] bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$request->category->icon()" /></span>
    <div class="min-w-0 flex-1">
        <div class="flex items-center justify-between gap-2.5">
            <p class="min-w-0 truncate text-[15.5px] font-bold">{{ $request->category->label() }}</p>
            <x-maintenance-chip :status="$request->status" />
        </div>
        <x-place :property="$request->property" common class="mt-1 block truncate text-[13px] font-semibold text-fg-2" />
        <p class="mt-1 line-clamp-2 text-[14px] leading-[1.6] text-fg-2 wrap-anywhere" dir="auto">{{ $request->description }}</p>
        <p class="mt-1.5 flex items-center gap-1.5 text-[12.5px] text-muted">
            <span>{{ $request->created_at->timezone('Asia/Beirut')->translatedFormat('j F Y') }}</span>
            @if ($request->priority === \App\Enums\MaintenancePriority::Urgent)
                <span aria-hidden="true">·</span>
                <x-priority-label :priority="$request->priority" />
            @endif
        </p>
    </div>
</a>
