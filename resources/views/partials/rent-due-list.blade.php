{{--
    Rent overdue or due within 7 days (the admin home): tenant and property, the date (red when overdue) and
    the amount. Each row opens the lease; the WhatsApp button sends the tenant the reminder.
--}}
<ul class="divide-y divide-line">
    @foreach ($leases as $lease)
        @php
            $next = $lease->nextDueInstallment();
            $overdue = $lease->overdueCents();
        @endphp
        <li wire:key="rent-due-{{ $lease->id }}" class="flex items-center gap-1" data-test="rent-due-row">
            <a href="{{ route('admin.leases.show', $lease) }}" wire:navigate class="pressable flex min-h-12 min-w-0 flex-1 items-center justify-between gap-3 py-2.5">
                <span class="min-w-0">
                    <span class="block truncate text-[14.5px] font-semibold"><bdi>{{ $lease->tenant->name }}</bdi></span>
                    <span class="block truncate text-[12.5px] text-muted"><bdi>{{ $lease->property->fullLabel() }}</bdi></span>
                </span>
                <span @class(['shrink-0 text-end text-[13px]', 'font-bold text-owes' => $overdue > 0, 'text-muted' => $overdue === 0])>
                    <bdi dir="ltr" class="block font-latin font-bold">{{ \App\Support\Money::format($overdue > 0 ? $overdue : $next->remainingCents()) }}</bdi>
                    {{ $overdue > 0 ? __('Overdue since :date', ['date' => $next->due_on->translatedFormat('j M')]) : __('Due :date', ['date' => $next->due_on->translatedFormat('j M')]) }}
                </span>
            </a>
            @if ($url = \App\Support\WhatsApp::rentReminderUrl($lease))
                <a href="{{ $url }}" target="_blank" rel="noopener" data-test="rent-due-whatsapp"
                   aria-label="{{ __('Send rent reminder to :name on WhatsApp', ['name' => $lease->tenant->name]) }}"
                   class="-me-2 flex size-11 shrink-0 items-center justify-center rounded-xl text-muted transition-colors hover:bg-fg/5 hover:text-fg">
                    <x-icon name="whatsapp" :size="19" />
                </a>
            @endif
        </li>
    @endforeach
</ul>
