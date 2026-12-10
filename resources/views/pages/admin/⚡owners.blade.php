<?php

use App\Enums\Role;
use App\Models\Apartment;
use App\Models\User;
use App\Support\Money;
use App\Support\Search;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Owners')] class extends Component {
    public const SORTS = ['name', 'balance'];

    /** Owing: a balance above zero. Settled: nothing owed (or in credit). Invited: has not created a password yet. */
    public const FILTERS = ['all', 'owing', 'settled', 'invited'];

    /** What is typed in the search box: name, phone, username, apartment number or building. Kept in the address (?q=). */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** Which owners are listed, together with the search. Kept in the address (?filter=). */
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

    /** Owners matching the search and the filter, each with their apartments and total balance ($owner->balance_cents). */
    #[Computed]
    public function owners()
    {
        $owners = User::where('role', Role::Owner)
            ->with(['apartments' => fn ($q) => $q->with('building:id,name')
                ->withSum('charges', 'amount_cents')
                ->withSum('payments', 'amount_cents')
                ->orderBy('number')])
            ->tap(fn (Builder $query) => Search::owners($query, $this->search))
            ->orderBy('name')
            ->get()
            ->each(fn (User $owner) => $owner->balance_cents = $owner->apartments->sum(fn (Apartment $a) => $a->balanceCents()));

        $owners = match ($this->filter) {
            'owing' => $owners->filter(fn (User $owner) => $owner->balance_cents > 0)->values(),
            'settled' => $owners->filter(fn (User $owner) => $owner->balance_cents <= 0)->values(),
            'invited' => $owners->filter(fn (User $owner) => $owner->accountStatus() === 'invited')->values(),
            default => $owners,
        };

        if ($this->sort === 'balance') {
            $owners = $owners->sortBy([['balance_cents', $this->direction], ['name', 'asc']])->values();
        } elseif ($this->direction === 'desc') {
            $owners = $owners->reverse()->values();
        }

        return $owners;
    }

    /** All owners and how many of them owe (the page's subtitle on desktop), whatever the search. */
    #[Computed]
    public function totals(): array
    {
        $balances = Apartment::whereNotNull('owner_id')
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->get(['id', 'owner_id'])
            ->groupBy('owner_id')
            ->map(fn ($apartments) => $apartments->sum(fn (Apartment $a) => $a->balanceCents()));

        return [
            'owners' => User::where('role', Role::Owner)->count(),
            'owing' => $balances->filter(fn (int $cents) => $cents > 0)->count(),
        ];
    }
}; ?>

@php
    $owners = $this->owners;
    $searching = trim($search) !== '';
    $filtered = $filter !== 'all';
    $filters = ['all' => __('All'), 'owing' => __('Owing'), 'settled' => __('Settled (filter)'), 'invited' => __('Invited (filter)')];
@endphp

<div class="flex flex-col gap-5 leading-[normal]">
    <x-page-header :title="__('Owners')" class="lg:hidden" />
    <x-page-header :title="__('Owners')" class="max-lg:hidden"
                   :description="trans_choice(':count owner|:count owners', $this->totals['owners']).' · '.__(':count owing', ['count' => $this->totals['owing']])" />

    {{-- Search as you type and the filters, on phones and desktop; both apply together. --}}
    @if ($this->totals['owners'] > 0)
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
            <div role="search" class="min-w-0 lg:flex-1">
                <x-search-input size="lg" wire:model.live.debounce.250ms="search" data-test="owner-search"
                                :placeholder="__('Search by name, phone or apartment')" :hint="__('Name, phone or apartment')" />
            </div>
            <div role="group" aria-label="{{ __('Show') }}" class="grid shrink-0 grid-cols-4 gap-0.5 rounded-[14px] bg-segment p-1 lg:flex lg:gap-1 lg:rounded-xl">
                @foreach ($filters as $key => $label)
                    <button type="button" wire:click="show('{{ $key }}')" data-test="filter-{{ $key }}" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                            class="h-11 truncate rounded-[11px] px-1 text-[13px] font-semibold text-muted transition-colors hover:text-fg aria-pressed:bg-ink aria-pressed:font-bold aria-pressed:text-gold lg:h-[38px] lg:rounded-[9px] lg:px-4 lg:text-[13.5px]">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @if ($owners->isEmpty())
        @if ($searching)
            <x-empty-state icon="search" data-test="no-results">{{ __('No owners match “:search”.', ['search' => trim($search)]) }}</x-empty-state>
        @elseif ($filtered && $this->totals['owners'] > 0)
            <x-empty-state icon="users" data-test="no-results">{{ __('No owners in this list.') }}</x-empty-state>
        @else
            <x-empty-state icon="users">{{ __('No owners yet. Add one from an apartment.') }}</x-empty-state>
        @endif
    @else
        @if ($searching || $filtered)
            <p class="-mt-2 text-[13px] text-muted lg:hidden" aria-live="polite">{{ trans_choice(':count result|:count results', $owners->count()) }}</p>
        @endif

        {{-- Desktop: a table, sorted on the server. --}}
        <x-data-table query="''" :label="__('Owners')" class="max-lg:hidden max-xl:[&_td]:px-3! max-xl:[&_th]:px-3!">
            @if ($searching || $filtered)
                <x-slot:toolbar>
                    <p class="text-[13px] text-muted" aria-live="polite">{{ $searching
                        ? trans_choice(':count result for “:search”|:count results for “:search”', $owners->count(), ['search' => trim($search)])
                        : trans_choice(':count result|:count results', $owners->count()) }}</p>
                </x-slot:toolbar>
            @endif
            <x-slot:head>
                <x-th key="name" server :sorted="$sort === 'name' ? $direction : null">{{ __('Owner') }}</x-th>
                <x-th class="max-xl:hidden">{{ __('Phone') }}</x-th>
                <x-th>{{ __('Apartments') }}</x-th>
                <x-th key="balance" end server :sorted="$sort === 'balance' ? $direction : null">{{ __('Balance') }}</x-th>
                <x-th>{{ __('Account') }}</x-th>
                <x-th><span class="sr-only">{{ __('Actions') }}</span></x-th>
            </x-slot:head>
            @foreach ($owners as $owner)
                <x-tr wire:key="owner-row-{{ $owner->id }}" :href="route('admin.owners.edit', $owner)">
                    <td>
                        <span class="flex items-center gap-2.5">
                            <span class="flex size-[34px] shrink-0 items-center justify-center rounded-full bg-gold-tint text-[13px] font-bold text-gold-text" aria-hidden="true">{{ $owner->initial() }}</span>
                            <span class="min-w-0">
                                <a href="{{ route('admin.owners.edit', $owner) }}" wire:navigate class="rounded-md font-semibold whitespace-nowrap hover:underline"><bdi>{{ $owner->name }}</bdi></a>
                                {{-- Below 1280px there is no room for a Phone column: the number goes under the name. --}}
                                <bdi dir="ltr" class="block w-fit text-[12.5px] whitespace-nowrap text-muted xl:hidden">{{ User::displayPhone($owner->phone) }}</bdi>
                            </span>
                        </span>
                    </td>
                    <td class="whitespace-nowrap text-fg-2 max-xl:hidden"><bdi dir="ltr">{{ User::displayPhone($owner->phone) }}</bdi></td>
                    <td class="text-fg-2">
                        @forelse ($owner->apartments as $apt)
                            <span class="whitespace-nowrap"><bdi>{{ $apt->building->name }}</bdi> <bdi class="font-latin font-semibold text-fg">{{ $apt->number }}</bdi></span>@if (! $loop->last)<span aria-hidden="true">, </span>@endif
                        @empty
                            <span class="text-muted">{{ __('No apartments') }}</span>
                        @endforelse
                    </td>
                    <td @class(['text-end font-latin font-bold whitespace-nowrap', 'text-owes' => $owner->balance_cents > 0, 'text-ok' => $owner->balance_cents <= 0])
                        data-balance="{{ $owner->balance_cents > 0 ? 'owes' : ($owner->balance_cents < 0 ? 'credit' : 'settled') }}">
                        <bdi dir="ltr">{{ $owner->balance_cents < 0 ? '−'.Money::format(-$owner->balance_cents) : Money::format($owner->balance_cents) }}</bdi>
                    </td>
                    <td><x-account-status :user="$owner" /></td>
                    @php($owes = $owner->balance_cents > 0)
                    <td class="text-end text-[13.5px] font-semibold whitespace-nowrap">
                        {{-- Owing: the reminder with what they owe; otherwise just the chat. --}}
                        <a href="{{ $owes ? WhatsApp::ownerReminderUrl($owner) : WhatsApp::chatUrl($owner) }}" target="_blank" rel="noopener"
                           data-test="whatsapp-{{ $owes ? 'reminder' : 'chat' }}"
                           aria-label="{{ $owes ? __('Send WhatsApp reminder to :name', ['name' => $owner->name]) : __('Open WhatsApp chat with :name', ['name' => $owner->name]) }}"
                           title="{{ $owes ? __('Send WhatsApp reminder') : __('Open WhatsApp chat') }}"
                           class="me-4 rounded-md hover:underline">{{ __('WhatsApp (link)') }}</a>
                        <a href="{{ route('admin.owners.edit', $owner) }}" wire:navigate class="rounded-md hover:underline">{{ __('Open') }}</a>
                    </td>
                </x-tr>
            @endforeach
        </x-data-table>

        <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
            @foreach ($owners as $owner)
                <li wire:key="owner-{{ $owner->id }}">
                    <a href="{{ route('admin.owners.edit', $owner) }}" wire:navigate class="pressable flex items-center gap-3 py-3">
                        <span class="flex size-[46px] shrink-0 items-center justify-center rounded-full bg-border text-[16px] font-bold" aria-hidden="true">{{ $owner->initial() }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <p class="min-w-0 truncate text-[15px] font-semibold"><bdi>{{ $owner->name }}</bdi></p>
                                <x-account-status :user="$owner" />
                            </div>
                            <p class="mt-0.5 text-[13px] text-muted"><bdi dir="ltr">{{ \App\Models\User::displayPhone($owner->phone) }}</bdi></p>
                            @if ($owner->apartments->isEmpty())
                                <p class="mt-1 text-[12.5px] text-muted">{{ __('No apartments') }}</p>
                            @else
                                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($owner->apartments as $apt)
                                        <li class="max-w-full truncate rounded-full bg-segment px-2.5 py-1 text-[12px] font-semibold text-fg-2"><bdi>{{ $apt->building->name }}</bdi> · <bdi class="font-latin">{{ $apt->number }}</bdi></li>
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
