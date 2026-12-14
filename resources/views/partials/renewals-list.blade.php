{{-- Yearly contracts to renew (the admin home): client, renewal date, overdue in red. Each opens the client. --}}
<ul class="divide-y divide-line">
    @foreach ($contracts as $contract)
        <li wire:key="renewal-{{ $contract->id }}">
            <a href="{{ route('admin.clients.show', $contract->client_id) }}" wire:navigate class="pressable flex min-h-12 items-center justify-between gap-3 py-2.5">
                <span class="min-w-0 flex-1 text-[14.5px] font-semibold"><bdi>{{ $contract->client->name }}</bdi></span>
                <span @class(['text-end text-[13px]', 'font-bold text-owes' => $contract->isOverdue(), 'text-muted' => ! $contract->isOverdue()])>
                    {{ $contract->isOverdue() ? __('Overdue since :date', ['date' => $contract->renews_on->translatedFormat('j M Y')]) : __('Renews :date', ['date' => $contract->renews_on->translatedFormat('j M Y')]) }}
                </span>
            </a>
        </li>
    @endforeach
</ul>
