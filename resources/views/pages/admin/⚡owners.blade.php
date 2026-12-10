<?php

use App\Enums\Role;
use App\Models\Apartment;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Owners')] class extends Component {
    public const SORTS = ['name', 'balance'];

    /** What is typed in the search box: name, phone, username, apartment number or building. Kept in the address (?q=). */
    #[Url(as: 'q', except: '')]
    public string $search = '';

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
    }

    public function sortBy(string $key): void
    {
        if (! in_array($key, self::SORTS, true)) {
            return;
        }

        $this->direction = $this->sort === $key && $this->direction === 'asc' ? 'desc' : 'asc';
        $this->sort = $key;
    }

    /** Owners matching the search, each with their apartments and total balance ($owner->balance_cents). */
    #[Computed]
    public function owners()
    {
        $owners = User::where('role', Role::Owner)
            ->with(['apartments' => fn ($q) => $q->with('building:id,name')
                ->withSum('charges', 'amount_cents')
                ->withSum('payments', 'amount_cents')
                ->orderBy('number')])
            ->tap(fn (Builder $query) => $this->applySearch($query))
            ->orderBy('name')
            ->get()
            ->each(fn (User $owner) => $owner->balance_cents = $owner->apartments->sum(fn (Apartment $a) => $a->balanceCents()));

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

    /**
     * Every word must match the owner's name, username, an apartment number or its building's name.
     * A number typed alone ("03 123 456", "+961 3 123 456") also matches the phone, however it is spaced.
     */
    private function applySearch(Builder $query): void
    {
        $search = trim(User::toLatinDigits($this->search));

        if ($search === '') {
            return;
        }

        $digits = preg_replace('/\D/', '', $search);
        $isNumber = preg_match('/^[\d\s+()\-.\/]+$/', $search) === 1 && strlen($digits) >= 2;

        if ($isNumber) {
            $digits = preg_replace('/^00/', '', $digits);
            // Lebanese numbers are stored without 961: "+961 3 123 456" finds 03123456.
            $phones = array_filter([$digits, str_starts_with($digits, '961') ? substr($digits, 3) : null]);

            $query->where(function (Builder $q) use ($phones, $search): void {
                foreach ($phones as $phone) {
                    $q->orWhere('phone', 'like', "%{$phone}%");
                }
                $q->orWhereHas('apartments', fn (Builder $a) => $a->where('number', 'like', '%'.str_replace('%', '', $search).'%'));
            });

            return;
        }

        foreach (preg_split('/\s+/u', str_replace('%', '', $search)) as $word) {
            $like = "%{$word}%";

            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)
                ->orWhere('username', 'like', $like)
                ->orWhereHas('apartments', fn (Builder $a) => $a->where('number', 'like', $like)
                    ->orWhereHas('building', fn (Builder $b) => $b->where('name', 'like', $like))));
        }
    }
}; ?>

@php
    $owners = $this->owners;
    $searching = trim($search) !== '';
@endphp

<div class="flex flex-col gap-5 leading-[normal]">
    <x-page-header :title="__('Owners')" class="lg:hidden" />
    <x-page-header :title="__('Owners')" class="max-lg:hidden"
                   :description="trans_choice(':count owner|:count owners', $this->totals['owners']).' · '.__(':count owing', ['count' => $this->totals['owing']])" />

    {{-- Search as you type, on phones and desktop: by name, phone or apartment. --}}
    @if ($searching || $owners->isNotEmpty())
        <div role="search">
            <x-search-input size="lg" wire:model.live.debounce.250ms="search" data-test="owner-search"
                            :placeholder="__('Search by name, phone or apartment')" :hint="__('Name, phone or apartment')" />
        </div>
    @endif

    @if ($owners->isEmpty())
        @if ($searching)
            <x-empty-state icon="search" data-test="no-results">{{ __('No owners match “:search”.', ['search' => trim($search)]) }}</x-empty-state>
        @else
            <x-empty-state icon="users">{{ __('No owners yet. Add one from an apartment.') }}</x-empty-state>
        @endif
    @else
        @if ($searching)
            <p class="-mt-2 text-[13px] text-muted lg:hidden" aria-live="polite">{{ trans_choice(':count result|:count results', $owners->count()) }}</p>
        @endif

        {{-- Desktop: a table, sorted on the server. --}}
        <x-data-table query="''" :label="__('Owners')" class="max-lg:hidden">
            @if ($searching)
                <x-slot:toolbar>
                    <p class="text-[13px] text-muted" aria-live="polite">{{ trans_choice(':count result for “:search”|:count results for “:search”', $owners->count(), ['search' => trim($search)]) }}</p>
                </x-slot:toolbar>
            @endif
            <x-slot:head>
                <x-th key="name" server :sorted="$sort === 'name' ? $direction : null">{{ __('Owner') }}</x-th>
                <x-th>{{ __('Phone') }}</x-th>
                <x-th>{{ __('Apartments') }}</x-th>
                <x-th key="balance" end server :sorted="$sort === 'balance' ? $direction : null">{{ __('Balance') }}</x-th>
                <x-th>{{ __('Account') }}</x-th>
                <x-th><span class="sr-only">{{ __('Open') }}</span></x-th>
            </x-slot:head>
            @foreach ($owners as $owner)
                <x-tr wire:key="owner-row-{{ $owner->id }}" :href="route('admin.owners.edit', $owner)">
                    <td>
                        <span class="flex items-center gap-2.5">
                            <span class="flex size-[34px] shrink-0 items-center justify-center rounded-full bg-gold-tint text-[13px] font-bold text-gold-text" aria-hidden="true">{{ $owner->initial() }}</span>
                            <a href="{{ route('admin.owners.edit', $owner) }}" wire:navigate class="min-w-0 rounded-md font-semibold hover:underline"><bdi>{{ $owner->name }}</bdi></a>
                        </span>
                    </td>
                    <td class="whitespace-nowrap text-fg-2"><bdi dir="ltr">{{ User::displayPhone($owner->phone) }}</bdi></td>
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
                    <td class="text-end"><a href="{{ route('admin.owners.edit', $owner) }}" wire:navigate class="rounded-md text-[13.5px] font-semibold hover:underline">{{ __('Open') }}</a></td>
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
