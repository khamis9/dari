<?php

use App\Enums\ContractType;
use App\Enums\Role;
use App\Models\Contract;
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
| Add or edit a client: name, phone, username, and their contract (yearly or one-time). A yearly
| contract renews a year after it starts unless another date is typed; its optional yearly fee is
| charged to one of the client's properties.
*/
new #[Title('Client')] class extends Component {
    #[Locked]
    public ?User $client = null;

    public string $name = '';
    public string $phone = '';
    public string $username = '';

    public string $contract_type = 'yearly';
    public string $starts_on = '';
    public string $renews_on = '';
    public string $yearly_fee = '';
    public string $fee_property_id = '';

    public function mount(?User $client = null): void
    {
        if ($client?->exists) {
            // Only client accounts (404 for an admin's or a concierge's id).
            $this->authorize('update', $client);

            $this->client = $client;
            $this->name = $client->name;
            $this->phone = User::editablePhone($client->phone);
            $this->username = $client->username;

            if ($contract = $client->contract) {
                $this->contract_type = $contract->type->value;
                $this->starts_on = $contract->starts_on->toDateString();
                $this->renews_on = $contract->renews_on?->toDateString() ?? '';
                $this->yearly_fee = $contract->yearly_fee_cents ? Money::toInput($contract->yearly_fee_cents) : '';
                $this->fee_property_id = (string) ($contract->fee_property_id ?? '');
            }
        } else {
            $this->authorize('viewAny', User::class);
        }

        if ($this->starts_on === '') {
            // "Today" is the manager's day in Beirut, not UTC's.
            $this->starts_on = Contract::today()->toDateString();
            $this->renews_on = Contract::today()->addYear()->toDateString();
        }
    }

    /** The renewal date follows the start date: a year later (it can still be changed by hand afterwards). */
    public function updatedStartsOn(): void
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->starts_on) === 1) {
            $this->renews_on = CarbonImmutable::parse($this->starts_on)->addYear()->toDateString();
        }
    }

    /** Where the yearly fee can be charged: the client's own units and standalone properties. */
    #[Computed]
    public function feeProperties()
    {
        return $this->client?->properties()->with('building:id,name')->orderBy('building_id')->orderBy('name')->get() ?? collect();
    }

    public function save(): void
    {
        $this->client ? $this->authorize('update', $this->client) : $this->authorize('viewAny', User::class);

        $this->username = Str::lower(trim(User::toLatinDigits($this->username)));
        $yearly = $this->contract_type === ContractType::Yearly->value;
        $feeCents = $yearly && trim($this->yearly_fee) !== '' ? Money::parse($this->yearly_fee) : null;

        // Someone who is already responsible for a building keeps that account: it becomes a client's.
        $account = $this->client ?? User::forNewClient($this->phone);

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ClientRules::phone($account->id),
            'username' => ClientRules::username($account->id),
            'contract_type' => ['required', Rule::enum(ContractType::class)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'renews_on' => $yearly ? ['required', 'date_format:Y-m-d', 'after:starts_on'] : ['nullable'],
            'yearly_fee' => ['nullable', function (string $attribute, mixed $value, Closure $fail) use ($feeCents): void {
                if (trim((string) $value) !== '' && ($feeCents === null || $feeCents <= 0)) {
                    $fail(__('Enter an amount like 125 or 125.50.'));
                } elseif ($feeCents > 100_000_000) {
                    $fail(__('The amount cannot be more than $1,000,000.'));
                }
            }],
            'fee_property_id' => $feeCents ? ['required', Rule::in($this->feeProperties->modelKeys())] : ['nullable'],
        ], [
            ...ClientRules::messages(),
            'fee_property_id.required' => __('Choose the property the yearly fee is charged to.'),
            'renews_on.after' => __('The renewal date must be after the start date.'),
        ], [
            'phone' => __('Phone'),
            'username' => __('Username'),
            'starts_on' => __('Start date'),
            'renews_on' => __('Renewal date'),
            'yearly_fee' => __('Yearly fee'),
            'fee_property_id' => __('Charged to'),
        ]);

        if ($this->username === '') {
            $this->username = $this->client === null && $account->exists ? $account->username : User::uniqueUsernameFromPhone($this->phone, $account->id);
        }

        // Back after being removed everywhere: access comes with a new setup link, as for a new account.
        $needsLink = $this->client === null && (! $account->exists || $account->isDeactivated());

        $contract = DB::transaction(function () use ($yearly, $feeCents, $account): Contract {
            $client = $account;

            $client->fill([
                'name' => trim($this->name),
                'phone' => $this->phone,
                'username' => $this->username,
            ]);

            if (! $client->exists) {
                // No password: the client creates their own from the setup link sent on WhatsApp.
                $client->password = Str::random(64);
            }

            if ($this->client === null) {
                $client->forceFill(['role' => Role::Client, 'deactivated_at' => null]);
            }

            $client->save();
            $this->client = $client;

            $contract = $client->contract ?? new Contract(['client_id' => $client->id]);
            $contract->fill([
                'type' => $this->contract_type,
                'starts_on' => $this->starts_on,
                'renews_on' => $yearly ? $this->renews_on : null,
                'yearly_fee_cents' => $feeCents,
                'fee_property_id' => $feeCents ? (int) $this->fee_property_id : null,
            ]);

            // A new renewal date: the client will be reminded of it.
            if ($contract->isDirty('renews_on')) {
                $contract->renewal_notified_for = null;
            }

            $contract->save();

            return $contract;
        });

        // The first year's fee, once a fee is set: dated on the start date, or (a fee added to an older
        // contract) on the start of the year that is running now.
        if ($contract->hasFee() && ! $contract->feeExpenses()->exists()) {
            $contract->chargeFee($contract->starts_on->max($contract->renews_on->copy()->subYear()));
        }

        if ($needsLink) {
            session()->flash('setup_link.'.$this->client->id, AccountSetup::newLink($this->client));
        } else {
            Flux::toast(variant: 'success', text: __('Client saved.'));
        }

        $this->redirectRoute('admin.clients.show', $this->client, navigate: true);
    }
}; ?>

@php($back = $client ? route('admin.clients.show', $client) : route('admin.clients.index'))

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="$client?->name ?? __('Clients')"
               :crumbs="$client
                   ? [[__('Clients'), route('admin.clients.index')], [$client->name, $back], [__('Edit client'), null]]
                   : [[__('Clients'), route('admin.clients.index')], [__('Add client'), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$client ? __('Edit client') : __('Add client')" />

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline lg:max-w-2xl">
            <flux:input wire:model="name" :label="__('Name')" required />
            <x-phone-input wire:model="phone" :label="__('Phone')"
                        :description="__('Lebanese number, or international with + and country code')" />
            <flux:input wire:model="username" :label="__('Username')" dir="ltr" autocapitalize="none" autocomplete="off"
                        :description="__('Optional. Leave empty to create one from the phone number.')" />

            <flux:fieldset class="flex flex-col gap-4 border-t border-line pt-5 [&>[data-flux-legend]]:mb-0!">
                <flux:legend>{{ __('Contract') }}</flux:legend>

                <flux:radio.group wire:model.live="contract_type" variant="segmented" data-test="contract-type">
                    @foreach (ContractType::cases() as $type)
                        <flux:radio :value="$type->value" :label="$type->label()" />
                    @endforeach
                </flux:radio.group>

                <div @class(['grid gap-3', 'grid-cols-2' => $contract_type === 'yearly'])>
                    <flux:input wire:model.live="starts_on" :label="__('Start date')" type="date" required dir="ltr" class="min-w-0" />
                    @if ($contract_type === 'yearly')
                        <flux:input wire:model="renews_on" :label="__('Renewal date')" type="date" required dir="ltr" class="min-w-0" data-test="renews-on" />
                    @endif
                </div>

                @if ($contract_type === 'yearly')
                    <flux:input wire:model.live.debounce.400ms="yearly_fee" :label="__('Yearly fee (USD)')" inputmode="decimal" dir="ltr" placeholder="0.00"
                                :description="__('Optional. Charged to the property below when the contract starts and each time it is renewed.')" />

                    @if ($this->feeProperties->isEmpty())
                        <p class="text-[13.5px] leading-relaxed text-muted">{{ __('Add a property for this client first to charge a yearly fee.') }}</p>
                        <flux:error name="fee_property_id" />
                    @else
                        <x-picker wire:model="fee_property_id" :label="__('Charged to')" :placeholder="__('Choose a property')"
                                  :options="$this->feeProperties->map(fn ($property) => ['value' => $property->id, 'label' => $property->fullLabel()])" />
                    @endif
                @endif
            </flux:fieldset>

            @unless ($client)
                <p class="text-[13.5px] leading-relaxed text-muted">{{ __('After saving, send the client an invite on WhatsApp to create their own password.') }}</p>
            @endunless

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" class="flex-1">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="$back">{{ __('Cancel') }}</x-button>
            </div>
        </form>
    </div>
</div>
