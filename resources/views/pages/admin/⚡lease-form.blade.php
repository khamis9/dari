<?php

use App\Enums\Role;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use App\Support\AccountSetup;
use App\Support\Money;
use App\Validation\ClientRules;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| A lease: the property (a unit or a standalone property), the tenant (picked, or added here and invited on
| WhatsApp), the dates, how often rent is paid, the rent of each lease year and notes. Saving makes the rent
| schedule. Once a rent payment is recorded the terms are fixed: only the signing and renewal dates and the
| notes can change. "Renew" opens this form filled in from the lease being renewed: the next period, the
| same tenant, property and frequency, last year's rent.
*/
new #[Title('Lease')] class extends Component {
    #[Locked]
    public ?Lease $lease = null;

    /** The lease this new one renews (the renew page). */
    #[Locked]
    public ?Lease $renewing = null;

    public string $property_id = '';

    /** "existing" = pick a tenant, "new" = add one here. */
    public string $tenantMode = 'existing';
    public string $tenant_id = '';
    public string $tenant_name = '';
    public string $tenant_phone = '';

    public string $starts_on = '';
    public string $ends_on = '';
    public string $signed_on = '';
    public string $renews_on = '';
    public string $frequency_months = '1';

    /** The rent of each lease year, year 1 first, as typed. @var list<string> */
    public array $rents = [''];

    public string $notes = '';

    /** $renewing: the renew page, a new lease from that one. */
    public function mount(?Lease $lease = null, ?Lease $renewing = null): void
    {
        if ($renewing?->exists) {
            $this->authorize('create', Lease::class);
            abort_if($renewing->isRenewed(), 404);
            $lease = $renewing;

            $this->renewing = $lease->load('rents');
            $this->property_id = (string) $lease->property_id;
            $this->tenant_id = (string) $lease->tenant_id;
            $this->frequency_months = (string) $lease->frequency_months;
            $this->setPeriod($lease->ends_on->addDay());
            $last = $lease->rents->last();
            $this->rents = array_fill(0, count($this->rents), $last ? Money::toInput($last->rent_cents) : '');

            return;
        }

        if ($lease?->exists) {
            $this->authorize('update', $lease);

            $this->lease = $lease->load('rents');
            $this->property_id = (string) $lease->property_id;
            $this->tenant_id = (string) $lease->tenant_id;
            $this->starts_on = $lease->starts_on->toDateString();
            $this->ends_on = $lease->ends_on->toDateString();
            $this->signed_on = (string) $lease->signed_on?->toDateString();
            $this->renews_on = $lease->renews_on->toDateString();
            $this->frequency_months = (string) $lease->frequency_months;
            $this->rents = $lease->rents->map(fn ($r) => Money::toInput($r->rent_cents))->values()->all() ?: [''];
            $this->notes = (string) $lease->notes;

            return;
        }

        $this->authorize('create', Lease::class);

        // From a property's or a tenant's page: already chosen.
        $property = request()->integer('property');
        if ($property && $this->properties->contains('id', $property)) {
            $this->property_id = (string) $property;
        }
        $tenant = request()->integer('tenant');
        if ($tenant && $this->tenants->contains('id', $tenant)) {
            $this->tenant_id = (string) $tenant;
        }
        if ($this->tenants->isEmpty()) {
            $this->tenantMode = 'new';
        }

        $this->setPeriod(Lease::today());
    }

    /** A year from $start (to the day before), the renewal on the end date, one rent per lease year. */
    private function setPeriod(CarbonImmutable|\Carbon\CarbonInterface $start): void
    {
        $start = CarbonImmutable::instance($start);
        $this->starts_on = $start->toDateString();
        $this->ends_on = $start->addYearNoOverflow()->subDay()->toDateString();
        $this->renews_on = $this->ends_on;
        $this->fitRents();
    }

    #[Computed]
    public function termsLocked(): bool
    {
        return $this->lease !== null && $this->lease->hasPayments();
    }

    /** What can be rented: units and standalone properties, never a building. */
    #[Computed]
    public function properties()
    {
        return Property::query()->chargeable()
            ->with('building:id,name', 'owner:id,name')
            ->orderByRaw('case when building_id is null then 1 else 0 end')
            ->orderBy('building_id')->orderBy('name')
            ->get();
    }

    #[Computed]
    public function tenants()
    {
        return User::where('role', Role::Tenant)->orderBy('name')->get(['id', 'name', 'phone']);
    }

    /** The start date moves the end (a year later) and the renewal with it; the rent fields follow the lease years. */
    public function updatedStartsOn(): void
    {
        if ($this->validDate($this->starts_on) && ! $this->termsLocked) {
            $this->setPeriod(CarbonImmutable::parse($this->starts_on));
        }
    }

    public function updatedEndsOn(): void
    {
        if ($this->validDate($this->ends_on) && ! $this->termsLocked) {
            $this->renews_on = $this->ends_on;
            $this->fitRents();
        }
    }

    /** One rent field per lease year: added ones start from the year before. */
    private function fitRents(): void
    {
        if (! $this->validDate($this->starts_on) || ! $this->validDate($this->ends_on) || $this->ends_on < $this->starts_on) {
            return;
        }

        $years = max(1, min(Lease::MAX_YEARS, Lease::yearCount(CarbonImmutable::parse($this->starts_on), CarbonImmutable::parse($this->ends_on))));
        $rents = array_slice(array_values($this->rents), 0, $years);

        while (count($rents) < $years) {
            $rents[] = $rents === [] ? '' : end($rents);
        }

        $this->rents = $rents;
    }

    private function validDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }

    /**
     * The schedule these terms make, for the preview: per lease year, how many installments and of what amount.
     *
     * @return list<array{year: int, count: int, amounts: list<int>, total: int}>
     */
    #[Computed]
    public function preview(): array
    {
        if (! $this->validDate($this->starts_on) || ! $this->validDate($this->ends_on) || $this->ends_on < $this->starts_on
            || ! in_array((int) $this->frequency_months, Lease::FREQUENCIES, true)) {
            return [];
        }

        $rents = [];
        foreach (array_values($this->rents) as $i => $typed) {
            $cents = Money::parse((string) $typed);
            if ($cents === null || $cents <= 0) {
                return [];
            }
            $rents[$i + 1] = $cents;
        }

        $start = CarbonImmutable::parse($this->starts_on);
        $end = CarbonImmutable::parse($this->ends_on);
        if ($end->gt($start->addYearsNoOverflow(Lease::MAX_YEARS))) {
            return [];
        }

        return collect(Lease::schedule($start, $end, (int) $this->frequency_months, $rents))
            ->groupBy('year')
            ->map(fn ($rows, $year) => [
                'year' => (int) $year,
                'count' => $rows->count(),
                'amounts' => $rows->pluck('amount_cents')->unique()->values()->all(),
                'total' => $rows->sum('amount_cents'),
            ])->values()->all();
    }

    public function save(): void
    {
        $this->lease ? $this->authorize('update', $this->lease) : $this->authorize('create', Lease::class);

        if ($this->termsLocked) {
            $this->saveDatesAndNotes();

            return;
        }

        $this->fitRents();
        $rentCents = array_map(fn ($typed) => Money::parse((string) $typed), array_values($this->rents));
        $new = $this->lease === null && $this->renewing === null && $this->tenantMode === 'new';

        $this->validate([
            'property_id' => ['required', Rule::in($this->properties->modelKeys())],
            'tenantMode' => ['required', Rule::in(['existing', 'new'])],
            'tenant_id' => $new ? ['nullable'] : ['required', Rule::in($this->tenants->modelKeys())],
            'tenant_name' => $new ? ['required', 'string', 'max:255'] : ['nullable'],
            'tenant_phone' => $new ? ClientRules::phone() : ['nullable'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->validDate($this->starts_on) && $this->validDate((string) $value)
                    && CarbonImmutable::parse($value)->gte(CarbonImmutable::parse($this->starts_on)->addYearsNoOverflow(Lease::MAX_YEARS))) {
                    $fail(__('A lease can last :years years at most.', ['years' => Lease::MAX_YEARS]));
                }
            }],
            'signed_on' => ['nullable', 'date_format:Y-m-d'],
            'renews_on' => ['required', 'date_format:Y-m-d'],
            'frequency_months' => ['required', Rule::in(Lease::FREQUENCIES)],
            'rents' => ['required', 'array', 'min:1'],
            'rents.*' => ['required', function (string $attribute, mixed $value, Closure $fail) use ($rentCents): void {
                $cents = $rentCents[(int) Str::afterLast($attribute, '.')] ?? null;
                if ($cents === null || $cents <= 0) {
                    $fail(__('Enter an amount like 2400 or 2400.50.'));
                } elseif ($cents > 100_000_000) {
                    $fail(__('The amount cannot be more than $1,000,000.'));
                }
            }],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            ...ClientRules::messages(),
            'ends_on.after' => __('The end date must be after the start date.'),
            'property_id.required' => __('Choose the property.'),
            'tenant_id.required' => __('Choose the tenant.'),
        ], [
            'tenant_name' => __('Name'),
            'tenant_phone' => __('Phone'),
            'starts_on' => __('Start date'),
            'ends_on' => __('End date'),
            'signed_on' => __('Signing date'),
            'renews_on' => __('Renewal date'),
        ]);

        // One lease at a time on a property: the periods may not overlap.
        $overlapping = Lease::where('property_id', (int) $this->property_id)
            ->when($this->lease, fn ($q) => $q->whereKeyNot($this->lease->id))
            ->whereDate('starts_on', '<=', $this->ends_on)
            ->whereDate('ends_on', '>=', $this->starts_on)
            ->with('tenant:id,name')
            ->first();

        if ($overlapping) {
            $this->addError('starts_on', __('This property is already rented to :name from :from to :to.', [
                'name' => $overlapping->tenant->name,
                'from' => $overlapping->starts_on->translatedFormat('j M Y'),
                'to' => $overlapping->ends_on->translatedFormat('j M Y'),
            ]));

            return;
        }

        $newTenant = null;

        $lease = DB::transaction(function () use ($new, $rentCents, &$newTenant): Lease {
            $tenantId = (int) $this->tenant_id;

            if ($new) {
                $newTenant = new User([
                    'name' => trim($this->tenant_name),
                    'phone' => $this->tenant_phone,
                    'username' => User::uniqueUsernameFromPhone($this->tenant_phone, null, 'tenant'),
                    // Nobody knows it: the tenant creates their own password from the setup link.
                    'password' => Str::random(64),
                ]);
                $newTenant->role = Role::Tenant;
                $newTenant->save();
                $tenantId = $newTenant->id;
            }

            $lease = $this->lease ?? new Lease(['previous_lease_id' => $this->renewing?->id]);
            $lease->fill([
                'property_id' => (int) $this->property_id,
                'tenant_id' => $tenantId,
                'starts_on' => $this->starts_on,
                'ends_on' => $this->ends_on,
                'signed_on' => $this->signed_on === '' ? null : $this->signed_on,
                'renews_on' => $this->renews_on,
                'frequency_months' => (int) $this->frequency_months,
                'notes' => trim($this->notes) === '' ? null : trim($this->notes),
            ]);
            $this->forgetRenewalReminders($lease);
            $lease->save();

            $rents = [];
            foreach ($rentCents as $i => $cents) {
                $rents[$i + 1] = $cents;
            }
            $lease->saveRents($rents);
            $lease->generateInstallments();

            return $lease;
        });

        if ($newTenant !== null) {
            session()->flash('setup_link.'.$newTenant->id, AccountSetup::newLink($newTenant));
        }

        Flux::toast(variant: 'success', text: $this->renewing ? __('Lease renewed.') : __('Lease saved.'));

        $this->redirectRoute('admin.leases.show', $lease, navigate: true);
    }

    /** Rent was paid: the schedule is fixed, only the signing and renewal dates and the notes change. */
    private function saveDatesAndNotes(): void
    {
        $this->validate([
            'signed_on' => ['nullable', 'date_format:Y-m-d'],
            'renews_on' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'signed_on' => __('Signing date'),
            'renews_on' => __('Renewal date'),
        ]);

        $this->lease->fill([
            'signed_on' => $this->signed_on === '' ? null : $this->signed_on,
            'renews_on' => $this->renews_on,
            'notes' => trim($this->notes) === '' ? null : trim($this->notes),
        ]);
        $this->forgetRenewalReminders($this->lease);
        $this->lease->save();

        Flux::toast(variant: 'success', text: __('Lease saved.'));

        $this->redirectRoute('admin.leases.show', $this->lease, navigate: true);
    }

    /** A new renewal date: the tenant will be reminded of it, 60 and 30 days before. */
    private function forgetRenewalReminders(Lease $lease): void
    {
        if ($lease->isDirty('renews_on')) {
            $lease->renewal_60_notified_for = null;
            $lease->renewal_30_notified_for = null;
        }
    }
}; ?>

@php
    $locked = $this->termsLocked;
    $back = match (true) {
        $lease !== null => route('admin.leases.show', $lease),
        $renewing !== null => route('admin.leases.show', $renewing),
        default => route('admin.rentals.index'),
    };
    $title = match (true) {
        $lease !== null => __('Edit lease'),
        $renewing !== null => __('Renew lease'),
        default => __('New lease'),
    };
    $fixedProperty = $lease ?? $renewing;
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="__('Rentals')"
               :crumbs="[[__('Rentals'), route('admin.rentals.index')], ...($fixedProperty ? [[$fixedProperty->property->fullLabel(), $back]] : []), [$title, null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$title">
            @if ($renewing)
                <x-slot:description>{{ __('The next period of :property for :name. The current lease and its payments are kept.', ['property' => $renewing->property->fullLabel(), 'name' => $renewing->tenant->name]) }}</x-slot:description>
            @endif
        </x-page-header>

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline lg:max-w-2xl">
            @if ($locked)
                <x-notice :heading="__('Rent was already paid on this lease.')" data-test="terms-locked">{{ __('Its dates, frequency and rent are fixed. You can still change the signing date, the renewal date and the notes.') }}</x-notice>
            @endif

            {{-- Property and tenant: fixed on a renewal and once the lease exists. --}}
            @if ($fixedProperty)
                <dl class="divide-y divide-line rounded-[16px] bg-segment/60 px-4">
                    <div class="flex min-h-11 items-center justify-between gap-4 py-2">
                        <dt class="text-[13.5px] text-muted">{{ __('Property') }}</dt>
                        <dd class="text-end text-[14px] font-semibold"><bdi>{{ $fixedProperty->property->fullLabel() }}</bdi></dd>
                    </div>
                    <div class="flex min-h-11 items-center justify-between gap-4 py-2">
                        <dt class="text-[13.5px] text-muted">{{ __('Tenant') }}</dt>
                        <dd class="text-end text-[14px] font-semibold"><bdi>{{ $fixedProperty->tenant->name }}</bdi></dd>
                    </div>
                </dl>
            @else
                <flux:select wire:model="property_id" :label="__('Property')" data-test="lease-property">
                    <flux:select.option value="">{{ __('Choose a property') }}</flux:select.option>
                    @foreach ($this->properties as $property)
                        <flux:select.option value="{{ $property->id }}">{{ $property->fullLabel() }}@if ($property->owner) · {{ $property->owner->name }}@endif</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:fieldset class="flex flex-col gap-3 [&>[data-flux-legend]]:mb-0!">
                    <flux:legend>{{ __('Tenant') }}</flux:legend>

                    <flux:radio.group wire:model.live="tenantMode" variant="segmented" data-test="tenant-mode">
                        <flux:radio value="existing" :label="__('Existing tenant')" :disabled="$this->tenants->isEmpty()" />
                        <flux:radio value="new" :label="__('New tenant')" />
                    </flux:radio.group>

                    @if ($tenantMode === 'existing')
                        <flux:select wire:model="tenant_id" :label="__('Tenant')" data-test="lease-tenant">
                            <flux:select.option value="">{{ __('Choose a tenant') }}</flux:select.option>
                            @foreach ($this->tenants as $tenant)
                                <flux:select.option value="{{ $tenant->id }}">{{ $tenant->name }} · &#x2066;{{ User::displayPhone($tenant->phone) }}&#x2069;</flux:select.option>
                            @endforeach
                        </flux:select>
                    @else
                        <flux:input wire:model="tenant_name" :label="__('Name')" required autocomplete="off" />
                        <flux:input wire:model="tenant_phone" :label="__('Phone')" type="tel" inputmode="tel" required dir="ltr" autocomplete="off"
                                    :description="__('Lebanese number, or international with + and country code')" />
                        <p class="text-[13.5px] leading-relaxed text-muted">{{ __('After saving, send the tenant an invite on WhatsApp to create their own password.') }}</p>
                    @endif
                </flux:fieldset>
            @endif

            <flux:fieldset class="flex flex-col gap-4 border-t border-line pt-5 [&>[data-flux-legend]]:mb-0!">
                <flux:legend>{{ __('Period') }}</flux:legend>

                <div class="grid grid-cols-2 gap-3">
                    <flux:input wire:model.live.blur="starts_on" :label="__('Start date')" type="date" required dir="ltr" class="min-w-0" :disabled="$locked" data-test="starts-on" />
                    <flux:input wire:model.live.blur="ends_on" :label="__('End date')" type="date" required dir="ltr" class="min-w-0" :disabled="$locked" data-test="ends-on" />
                    <flux:input wire:model="signed_on" :label="__('Signing date')" type="date" dir="ltr" class="min-w-0" />
                    <flux:input wire:model="renews_on" :label="__('Renewal date')" type="date" required dir="ltr" class="min-w-0" data-test="renews-on" />
                </div>
            </flux:fieldset>

            <flux:fieldset class="flex flex-col gap-4 border-t border-line pt-5 [&>[data-flux-legend]]:mb-0!">
                <flux:legend>{{ __('Rent') }}</flux:legend>

                <flux:select wire:model.live="frequency_months" :label="__('Paid every')" :disabled="$locked" data-test="frequency">
                    @foreach (Lease::FREQUENCIES as $months)
                        <flux:select.option :value="(string) $months">{{ Lease::frequencyLabel($months) }}</flux:select.option>
                    @endforeach
                </flux:select>

                <div class="grid grid-cols-2 gap-3">
                    @foreach ($rents as $i => $rent)
                        <flux:input wire:model.live.debounce.400ms="rents.{{ $i }}" wire:key="rent-{{ $i }}" :label="__('Year :year rent (USD)', ['year' => $i + 1])"
                                    inputmode="decimal" required dir="ltr" placeholder="0.00" class="min-w-0" :disabled="$locked" data-test="rent-{{ $i + 1 }}" />
                    @endforeach
                </div>
                <p class="-mt-1 text-[13px] leading-relaxed text-muted">{{ __('The whole year’s rent. Each installment is its share: for example $2,400 a year paid every 3 months is $600.') }}</p>

                @if ($this->preview !== [])
                    <ul class="flex flex-col gap-1.5 rounded-[16px] bg-gold-tint px-4 py-3 text-[13.5px]" data-test="schedule-preview">
                        @foreach ($this->preview as $year)
                            <li class="flex items-baseline justify-between gap-3">
                                <span class="font-semibold">{{ __('Year :year', ['year' => $year['year']]) }}</span>
                                <span class="text-end text-fg-2">
                                    {{ trans_choice(':count installment|:count installments', $year['count']) }} ·
                                    <bdi dir="ltr" class="font-latin font-semibold text-fg">{{ collect($year['amounts'])->map(fn ($c) => Money::format($c))->implode(' / ') }}</bdi>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <p class="text-[13.5px] text-muted">{{ __('Payment method') }}: <span class="font-semibold text-fg">{{ __('Cash') }}</span></p>
            </flux:fieldset>

            <flux:textarea wire:model="notes" :label="__('Notes')" rows="3" />

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" variant="gold" class="flex-1" data-test="save-lease">{{ $renewing ? __('Renew') : __('Save') }}</x-button>
                <x-button variant="link" :href="$back">{{ __('Cancel') }}</x-button>
            </div>
        </form>
    </div>
</div>
