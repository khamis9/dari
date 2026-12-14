{{-- Services overdue or due within 7 days (the admin home): what, for whom, the date (red once passed) and the cost. Each opens its service. --}}
<ul class="divide-y divide-line">
    @foreach ($items as $item)
        @php($cents = $item->expectedCents())
        <li wire:key="service-due-{{ $item->id }}" data-test="service-due-row">
            <a href="{{ route('admin.services.show', $item->service_id) }}" wire:navigate class="pressable flex min-h-12 items-center justify-between gap-3 py-2.5">
                <span class="min-w-0 flex-1">
                    <span class="line-clamp-2 text-[14.5px] font-semibold wrap-anywhere"><bdi>{{ $item->service->displayTitle() }}</bdi></span>
                    <x-service-place :service="$item->service" class="line-clamp-2 text-[12.5px] text-muted wrap-anywhere" />
                </span>
                <span @class(['shrink-0 text-end text-[13px]', 'font-bold text-owes' => $item->isOverdue(), 'text-muted' => ! $item->isOverdue()])>
                    @if ($cents !== null)<bdi dir="ltr" class="block font-latin font-bold">{{ \App\Support\Money::format($cents) }}</bdi>@endif
                    {{ $item->isOverdue() ? __('Overdue since :date', ['date' => $item->due_on->translatedFormat('j M')]) : __('Due :date', ['date' => $item->due_on->translatedFormat('j M')]) }}
                </span>
            </a>
        </li>
    @endforeach
</ul>
