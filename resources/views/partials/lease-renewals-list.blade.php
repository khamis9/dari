{{--
    Leases renewing within 60 days, or past their renewal date, not renewed yet (the admin home). Each row
    opens the lease; the WhatsApp button asks the tenant about the renewal.
--}}
<ul class="divide-y divide-line">
    @foreach ($leases as $lease)
        @php($late = $lease->daysToRenewal() < 0)
        <li wire:key="lease-renewal-{{ $lease->id }}" class="flex items-center gap-1" data-test="lease-renewal-row">
            <a href="{{ route('admin.leases.show', $lease) }}" wire:navigate class="pressable flex min-h-12 min-w-0 flex-1 items-center justify-between gap-3 py-2.5">
                <span class="min-w-0">
                    <span class="block truncate text-[14.5px] font-semibold"><bdi>{{ $lease->tenant->name }}</bdi></span>
                    <span class="block truncate text-[12.5px] text-muted"><bdi>{{ $lease->property->fullLabel() }}</bdi></span>
                </span>
                <span @class(['shrink-0 text-end text-[13px]', 'font-bold text-owes' => $late || $lease->daysToRenewal() <= 30, 'text-muted' => ! $late && $lease->daysToRenewal() > 30])>
                    {{ $late ? __('Overdue since :date', ['date' => $lease->renews_on->translatedFormat('j M Y')]) : __('Renews :date', ['date' => $lease->renews_on->translatedFormat('j M Y')]) }}
                </span>
            </a>
            <a href="{{ \App\Support\WhatsApp::leaseRenewalUrl($lease) }}" target="_blank" rel="noopener" data-test="lease-renewal-whatsapp"
               aria-label="{{ __('Send renewal reminder to :name on WhatsApp', ['name' => $lease->tenant->name]) }}"
               class="-me-2 flex size-11 shrink-0 items-center justify-center rounded-xl text-muted transition-colors hover:bg-fg/5 hover:text-fg">
                <x-icon name="whatsapp" :size="19" />
            </a>
        </li>
    @endforeach
</ul>
