<?php

use App\Enums\Role;
use App\Models\Contract;
use App\Models\Property;
use App\Models\User;
use App\Support\Money;
use App\Support\Search;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Clients')] class extends Component {
    public const SORTS = ['name', 'balance'];

    /**
     * Owing: a balance above zero. Settled: nothing owed (or in credit). Invited: has not created a password yet.
     * Renewal: a yearly contract that renews within 30 days, or should have.
     */
    public const FILTERS = ['all', 'owing', 'settled', 'invited', 'renewal'];

    /** What is typed in the search box: name, phone, username, property or building. Kept in the address (?q=). */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** Which clients are listed, together with the search. Kept in the address (?filter=). */
    #[Url(except: 'all')]
    public string $filter = 'all';

    /** Desktop table order. */
    #[Url(except: 'name')]
    public string $sort = 'name';

    #[Url(as: 'dir', except: 'asc')]
    public string $direction = 'asc';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);

        if (! in_array($this->sort, self::SORTS, true)) {
            $this->sort = 'name';
        }
        $this->direction = $this->direction === 'desc' ? 'desc' : 'asc';

        if (! in_array($this->filter, self::FILTERS, true)) {
            $this->filter = 'all';
        }
    }

    public function show(string $filter): void
    {
        $this->filter = in_array($filter, self::FILTERS, true) ? $filter : 'all';
    }

    public function sortBy(string $key): void
    {
        if (! in_array($key, self::SORTS, true)) {
            return;
        }

        $this->direction = $this->sort === $key && $this->direction === 'asc' ? 'desc' : 'asc';
        $this->sort = $key;
    }

    /** Clients matching the search and the filter, each with their properties and total balance ($client->balance_cents). */
    #[Computed]
    public function owners()
    {
        $owners = User::where('role', Role::Client)
            ->with(['contract', 'properties' => fn ($q) => $q->with('building:id,name')
                ->withSum('charges', 'amount_cents')
                ->withSum('payments', 'amount_cents')
                ->orderBy('name')])
            ->tap(fn (Builder $query) => Search::clients($query, $this->search))
            ->orderBy('name')
            ->get()
            ->each(fn (User $owner) => $owner->balance_cents = $owner->properties->sum(fn (Property $a) => $a->balanceCents()));

        $owners = match ($this->filter) {
            'owing' => $owners->filter(fn (User $owner) => $owner->balance_cents > 0)->values(),
            'settled' => $owners->filter(fn (User $owner) => $owner->balance_cents <= 0)->values(),
            'invited' => $owners->filter(fn (User $owner) => $owner->accountStatus() === 'invited')->values(),
            'renewal' => $owners->filter(fn (User $owner) => $owner->contract?->isDue() === true)->values(),
            default => $owners,
        };

        if ($this->sort === 'balance') {
            $owners = $owners->sortBy([['balance_cents', $this->direction], ['name', 'asc']])->values();
        } elseif ($this->direction === 'desc') {
            $owners = $owners->reverse()->values();
        }

        return $owners;
    }

    /** All clients and how many of them owe (the page's subtitle on desktop), whatever the search. */
    #[Computed]
    public function totals(): array
    {
        $balances = Property::whereNotNull('owner_id')
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->get(['id', 'owner_id'])
            ->groupBy('owner_id')
            ->map(fn ($properties) => $properties->sum(fn (Property $a) => $a->balanceCents()));

        return [
            'owners' => User::where('role', Role::Client)->count(),
            'owing' => $balances->filter(fn (int $cents) => $cents > 0)->count(),
        ];
    }
}; ?>

@php
    $owners = $this->owners;
    $searching = trim($search) !== '';
    $filtered = $filter !== 'all';
    $filters = ['all' => __('All'), 'owing' => __('Owing'), 'settled' => __('Settled (filter)'), 'invited' => __('Invited (filter)'), 'renewal' => __('Renewal due (filter)')];
@endphp

<div class="flex flex-col gap-5 leading-[normal]">
    <x-page-header :title="__('Clients')" class="lg:hidden">
        <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.clients.create')" aria-label="{{ __('Add client') }}">{{ __('Add') }}</x-button>
    </x-page-header>
    <x-page-header :title="__('Clients')" class="max-lg:hidden"
                   :description="trans_choice(':count client|:count clients', $this->totals['owners']).' · '.__(':count owing', ['count' => $this->totals['owing']])">
        <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.clients.create')">{{ __('Add client') }}</x-button>
        <x-notification-bell class="size-11 rounded-xl border border-border bg-surface" />
    </x-page-header>

    {{-- Search as you type and the filters, on phones and desktop; both apply together. --}}
    @if ($this->totals['owners'] > 0)
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
            <div role="search" class="min-w-0 lg:flex-1">
                <x-search-input size="lg" wire:model.live.debounce.250ms="search" data-test="owner-search"
                                :placeholder="__('Search by name, phone or property')" :hint="__('Name, phone or property')" />
            </div>
            <div role="group" aria-label="{{ __('Show') }}" class="flex shrink-0 flex-wrap gap-0.5 rounded-[14px] bg-segment p-1 lg:flex-nowrap lg:gap-1 lg:rounded-xl">
                @foreach ($filters as $key => $label)
                    <button type="button" wire:click="show('{{ $key }}')" data-test="filter-{{ $key }}" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                            class="h-11 flex-1 truncate rounded-[11px] px-2.5 text-[13px] font-semibold text-muted transition-colors hover:text-fg aria-pressed:bg-ink aria-pressed:font-bold aria-pressed:text-gold lg:h-[38px] lg:flex-none lg:overflow-visible lg:rounded-[9px] lg:px-3 lg:text-[13.5px] lg:whitespace-nowrap xl:px-4">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @if ($owners->isEmpty())
        @if ($searching)
            <x-empty-state icon="search" data-test="no-results">{{ __('No clients match “:search”.', ['search' => trim($search)]) }}</x-empty-state>
        @elseif ($filtered && $this->totals['owners'] > 0)
            <x-empty-state icon="users" data-test="no-results">{{ __('No clients in this list.') }}</x-empty-state>
        @else
            <x-empty-state icon="users">{{ __('No clients yet.') }}</x-empty-state>
        @endif
    @else
        @if ($searching || $filtered)
            <p class="-mt-2 text-[13px] text-muted lg:hidden" aria-live="polite">{{ trans_choice(':count result|:count results', $owners->count()) }}</p>
        @endif

        {{-- Desktop: a table, sorted on the server. --}}
        <x-data-table query="''" :label="__('Clients')" class="max-lg:hidden max-[1440px]:[&_td]:px-3! max-[1440px]:[&_th]:px-3!">
            @if ($searching || $filtered)
                <x-slot:toolbar>
                    <p class="text-[13px] text-muted" aria-live="polite">{{ $searching
                        ? trans_choice(':count result for “:search”|:count results for “:search”', $owners->count(), ['search' => trim($search)])
                        : trans_choice(':count result|:count results', $owners->count()) }}</p>
                </x-slot:toolbar>
            @endif
            <x-slot:head>
                <x-th key="name" server :sorted="$sort === 'name' ? $direction : null">{{ __('Client') }}</x-th>
                <x-th class="max-[1440px]:hidden">{{ __('Phone') }}</x-th>
                <x-th>{{ __('Properties') }}</x-th>
                <x-th class="max-[1440px]:hidden">{{ __('Contract') }}</x-th>
                <x-th key="balance" end server :sorted="$sort === 'balance' ? $direction : null">{{ __('Net balance') }}</x-th>
                <x-th>{{ __('Account') }}</x-th>
                <x-th><span class="sr-only">{{ __('Actions') }}</span></x-th>
            </x-slot:head>
            @foreach ($owners as $owner)
                <x-tr wire:key="owner-row-{{ $owner->id }}" :href="route('admin.clients.show', $owner)">
                    <td>
                        <span class="flex items-center gap-2.5">
                            <span class="flex size-[34px] shrink-0 items-center justify-center rounded-full bg-gold-tint text-[13px] font-bold text-gold-text" aria-hidden="true">{{ $owner->initial() }}</span>
                            <span class="min-w-0">
                                <a href="{{ route('admin.clients.show', $owner) }}" wire:navigate class="rounded-md font-semibold whitespace-nowrap hover:underline"><bdi>{{ $owner->name }}</bdi></a>
                                {{-- Below 1440px there is no room for the Phone and Contract columns: they go under the name. --}}
                                <span class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 min-[1440px]:hidden">
                                    <bdi dir="ltr" class="block w-fit text-[12.5px] whitespace-nowrap text-muted">{{ User::displayPhone($owner->phone) }}</bdi>
                                    <x-contract-chip :contract="$owner->contract" />
                                </span>
                            </span>
                        </span>
                    </td>
                    <td class="whitespace-nowrap text-fg-2 max-[1440px]:hidden"><bdi dir="ltr">{{ User::displayPhone($owner->phone) }}</bdi></td>
                    <td class="text-fg-2">
                        @forelse ($owner->properties as $apt)
                            <span class="whitespace-nowrap">@if ($apt->building)<bdi>{{ $apt->building->name }}</bdi> <bdi class="font-latin font-semibold text-fg">{{ $apt->name }}</bdi>@else<bdi class="font-semibold text-fg">{{ $apt->name }}</bdi>@endif</span>@if (! $loop->last)<span aria-hidden="true">, </span>@endif
                        @empty
                            <span class="text-muted">{{ __('No properties') }}</span>
                        @endforelse
                    </td>
                    <td class="max-[1440px]:hidden"><x-contract-chip :contract="$owner->contract" /></td>
                    <td @class(['text-end font-latin font-bold whitespace-nowrap', 'text-owes' => $owner->balance_cents > 0, 'text-ok' => $owner->balance_cents <= 0])
                        data-balance="{{ $owner->balance_cents > 0 ? 'owes' : ($owner->balance_cents < 0 ? 'credit' : 'settled') }}">
                        <bdi dir="ltr">{{ $owner->balance_cents < 0 ? '−'.Money::format(-$owner->balance_cents) : Money::format($owner->balance_cents) }}</bdi>
                    </td>
                    <td><x-account-status :user="$owner" /></td>
                    @php($owes = $owner->balance_cents > 0)
                    <td class="text-end text-[13.5px] font-semibold whitespace-nowrap">
                        {{-- Owing: the reminder with what they owe; otherwise just the chat. --}}
                        <a href="{{ $owes ? WhatsApp::clientReminderUrl($owner) : WhatsApp::chatUrl($owner) }}" target="_blank" rel="noopener"
                           data-test="whatsapp-{{ $owes ? 'reminder' : 'chat' }}"
                           aria-label="{{ $owes ? __('Send WhatsApp reminder to :name', ['name' => $owner->name]) : __('Open WhatsApp chat with :name', ['name' => $owner->name]) }}"
                           title="{{ $owes ? __('Send WhatsApp reminder') : __('Open WhatsApp chat') }}"
                           class="me-4 rounded-md hover:underline">{{ __('WhatsApp (link)') }}</a>
                        <a href="{{ route('admin.clients.show', $owner) }}" wire:navigate class="rounded-md hover:underline">{{ __('Open') }}</a>
                    </td>
                </x-tr>
            @endforeach
        </x-data-table>

        <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
            @foreach ($owners as $owner)
                <li wire:key="owner-{{ $owner->id }}">
                    <a href="{{ route('admin.clients.show', $owner) }}" wire:navigate class="pressable flex items-center gap-3 py-3">
                        <span class="flex size-[46px] shrink-0 items-center justify-center rounded-full bg-border text-[16px] font-bold" aria-hidden="true">{{ $owner->initial() }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <p class="min-w-0 truncate text-[15px] font-semibold"><bdi>{{ $owner->name }}</bdi></p>
                                <x-account-status :user="$owner" />
                            </div>
                            <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-muted"><bdi dir="ltr">{{ \App\Models\User::displayPhone($owner->phone) }}</bdi> <x-contract-chip :contract="$owner->contract" /></p>
                            @if ($owner->properties->isEmpty())
                                <p class="mt-1 text-[12.5px] text-muted">{{ __('No properties') }}</p>
                            @else
                                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($owner->properties as $apt)
                                        <li class="max-w-full truncate rounded-full bg-segment px-2.5 py-1 text-[12px] font-semibold text-fg-2">@if ($apt->building)<bdi>{{ $apt->building->name }}</bdi> · <bdi class="font-latin">{{ $apt->name }}</bdi>@else<bdi>{{ $apt->name }}</bdi>@endif</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                        <x-icon name="forward" :size="18" class="text-muted" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
