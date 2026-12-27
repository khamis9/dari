<?php

use App\Livewire\Concerns\ManagesAccountAccess;
use App\Models\Lease;
use App\Models\User;
use App\Support\Money;
use App\Support\WhatsApp;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| A tenant: contact, login access (setup link on WhatsApp, or a temporary password) and their leases, the
| current ones first.
*/
new #[Title('Tenant')] class extends Component {
    use ManagesAccountAccess;

    public User $tenant;

    public function mount(User $tenant): void
    {
        $this->authorize('manageTenant', $tenant);

        $this->tenant = $tenant;

        $this->takeFlashedInvite();
    }

    #[Computed]
    public function leases()
    {
        return $this->tenant->leases()
            ->with(['property.building:id,name', 'rents', 'nextLease:id,previous_lease_id', 'installments' => fn ($q) => $q->withSum('payments', 'amount_cents')])
            ->orderByDesc('starts_on')
            ->get();
    }

    protected function accountUser(): User
    {
        return $this->tenant;
    }

    protected function authorizeAccountAccess(): void
    {
        $this->authorize('manageTenant', $this->tenant);
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.rentals.index')" :label="__('Rentals')"
               :crumbs="[[__('Rentals'), route('admin.rentals.index')], [$tenant->name, null]]">
        <x-button variant="link" size="sm" :href="route('admin.tenants.edit', $tenant)">{{ __('Edit') }}</x-button>
    </x-top-bar>

    <x-page-header :title="$tenant->name" class="mb-5 max-lg:hidden">
        <x-slot:description><bdi dir="ltr">{{ User::displayPhone($tenant->phone) }}</bdi></x-slot:description>
        <x-button variant="link" size="sm" :href="route('admin.tenants.edit', $tenant)">{{ __('Edit') }}</x-button>
        <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.leases.create', ['tenant' => $tenant->id])">{{ __('New lease') }}</x-button>
    </x-page-header>

    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <div class="flex flex-col gap-[18px] lg:gap-4">
            <section class="flex items-center gap-3.5 lg:hidden">
                <span class="flex size-[60px] shrink-0 items-center justify-center rounded-full bg-gold-tint text-[22px] font-bold text-gold-text" aria-hidden="true">{{ $tenant->initial() }}</span>
                <div class="min-w-0">
                    <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $tenant->name }}</bdi></h1>
                    <p class="mt-[3px] flex flex-wrap items-center gap-2 text-[13.5px] text-muted">
                        <bdi dir="ltr">{{ User::displayPhone($tenant->phone) }}</bdi>
                        <x-account-status :user="$tenant" />
                    </p>
                </div>
            </section>

            <x-button icon="whatsapp" variant="link" :href="WhatsApp::chatUrl($tenant)" target="_blank" rel="noopener" class="self-start">{{ __('Open WhatsApp chat') }}</x-button>

            <x-account-access :user="$tenant" :invite-url="$inviteUrl" :temporary-password="$temporaryPassword" />
        </div>

        <section class="flex flex-col gap-2.5" aria-labelledby="tenant-leases">
            <div class="flex items-center justify-between gap-3">
                <h2 id="tenant-leases" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Leases') }}</h2>
                <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.leases.create', ['tenant' => $tenant->id])" class="lg:hidden" data-test="add-lease">{{ __('New lease') }}</x-button>
            </div>

            @if ($this->leases->isEmpty())
                <x-empty-state icon="key">{{ __('No leases yet.') }}</x-empty-state>
            @else
                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                    @foreach ($this->leases as $lease)
                        @php($next = $lease->nextDueInstallment())
                        @php($overdue = $lease->overdueCents())
                        <li wire:key="tenant-lease-{{ $lease->id }}">
                            <a href="{{ route('admin.leases.show', $lease) }}" wire:navigate class="pressable flex items-center gap-3 py-3.5" data-test="tenant-lease">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[15px] font-bold"><bdi>{{ $lease->property->fullLabel() }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">{{ $lease->starts_on->translatedFormat('j M Y') }} – {{ $lease->ends_on->translatedFormat('j M Y') }}</p>
                                    @if ($next)
                                        <p @class(['mt-0.5 text-[12.5px]', 'font-semibold text-owes' => $overdue > 0, 'text-muted' => $overdue === 0])>
                                            {{-- As on Rentals: everything late, or else the next installment. --}}
                                            {{ $overdue > 0 ? \App\Enums\RentStatus::Overdue->label() : __('Next due') }}: {{ $next->due_on->translatedFormat('j M Y') }} · <bdi dir="ltr">{{ Money::format($overdue > 0 ? $overdue : $next->remainingCents()) }}</bdi>
                                        </p>
                                    @endif
                                </div>
                                <x-lease-chip :lease="$lease" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
