<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\AccountSetup;
use App\Validation\ClientRules;
use Flux\Flux;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| Add or edit a tenant: name, phone and username. A new tenant gets a setup link to send on WhatsApp, to
| create their own password, like a client.
*/
new #[Title('Tenant')] class extends Component {
    #[Locked]
    public ?User $tenant = null;

    public string $name = '';
    public string $phone = '';
    public string $username = '';

    public function mount(?User $tenant = null): void
    {
        if ($tenant?->exists) {
            // Only tenant accounts (404 for a client's or an admin's id).
            $this->authorize('manageTenant', $tenant);

            $this->tenant = $tenant;
            $this->name = $tenant->name;
            $this->phone = User::editablePhone($tenant->phone);
            $this->username = $tenant->username;
        } else {
            $this->authorize('viewAny', User::class);
        }
    }

    public function save(): void
    {
        $this->tenant ? $this->authorize('manageTenant', $this->tenant) : $this->authorize('viewAny', User::class);

        $this->username = Str::lower(trim(User::toLatinDigits($this->username)));

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ClientRules::phone($this->tenant?->id),
            'username' => ClientRules::username($this->tenant?->id),
        ], ClientRules::messages(), [
            'phone' => __('Phone'),
            'username' => __('Username'),
        ]);

        if ($this->username === '') {
            $this->username = User::uniqueUsernameFromPhone($this->phone, $this->tenant?->id, 'tenant');
        }

        $isNew = $this->tenant === null;
        $tenant = $this->tenant ?? new User;
        $tenant->fill(['name' => trim($this->name), 'phone' => $this->phone, 'username' => $this->username]);

        if ($isNew) {
            // No password: the tenant creates their own from the setup link sent on WhatsApp.
            $tenant->role = Role::Tenant;
            $tenant->password = Str::random(64);
        }

        $tenant->save();

        if ($isNew) {
            session()->flash('setup_link.'.$tenant->id, AccountSetup::newLink($tenant));
        } else {
            Flux::toast(variant: 'success', text: __('Tenant saved.'));
        }

        $this->redirectRoute('admin.tenants.show', $tenant, navigate: true);
    }
}; ?>

@php($back = $tenant ? route('admin.tenants.show', $tenant) : route('admin.rentals.index'))

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="$tenant?->name ?? __('Rentals')"
               :crumbs="$tenant
                   ? [[__('Rentals'), route('admin.rentals.index')], [$tenant->name, $back], [__('Edit tenant'), null]]
                   : [[__('Rentals'), route('admin.rentals.index')], [__('Add tenant'), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$tenant ? __('Edit tenant') : __('Add tenant')" />

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline lg:max-w-2xl">
            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:input wire:model="phone" :label="__('Phone')" type="tel" inputmode="tel" required dir="ltr"
                        :description="__('Lebanese number, or international with + and country code')" />
            <flux:input wire:model="username" :label="__('Username')" dir="ltr" autocapitalize="none" autocomplete="off"
                        :description="__('Optional. Leave empty to create one from the phone number.')" />

            @unless ($tenant)
                <p class="text-[13.5px] leading-relaxed text-muted">{{ __('After saving, send the tenant an invite on WhatsApp to create their own password.') }}</p>
            @endunless

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" class="flex-1">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="$back">{{ __('Cancel') }}</x-button>
            </div>
        </form>
    </div>
</div>
