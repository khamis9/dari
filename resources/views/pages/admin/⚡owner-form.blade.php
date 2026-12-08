<?php

use App\Models\User;
use App\Validation\OwnerRules;
use Flux\Flux;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Owner')] class extends Component {
    public User $owner;

    public string $name = '';
    public string $phone = '';
    public string $username = '';
    public string $password = '';

    public function mount(User $owner): void
    {
        // Only owner accounts (404 for the admin account or any other id).
        $this->authorize('update', $owner);

        $this->owner = $owner;
        $this->name = $owner->name;
        $this->phone = $owner->phone;
        $this->username = $owner->username;
    }

    public function save(): void
    {
        $this->authorize('update', $this->owner);

        $this->username = Str::lower(trim(User::toLatinDigits($this->username)));

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => OwnerRules::phone($this->owner->id),
            'username' => OwnerRules::username($this->owner->id),
        ], OwnerRules::messages(), [
            'phone' => __('Phone'),
            'username' => __('Username'),
        ]);

        if ($this->username === '') {
            $this->username = User::uniqueUsernameFromPhone($this->phone, $this->owner->id);
        }

        $this->owner->update([
            'name' => trim($this->name),
            'phone' => $this->phone,
            'username' => $this->username,
        ]);

        $this->phone = $this->owner->phone;

        Flux::toast(variant: 'success', text: __('Owner saved.'));
    }

    /**
     * Forgotten passwords: the manager sets a new one and tells the owner. The owner's other
     * sessions (and "remember me" logins) end on their next request: AuthenticateSession.
     */
    public function setPassword(): void
    {
        $this->authorize('update', $this->owner);

        $this->validate(['password' => OwnerRules::password()]);

        $this->owner->update(['password' => $this->password]);
        $this->reset('password');

        Flux::toast(variant: 'success', text: __('New password set. Tell the owner.'));
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.owners.index')" :label="__('Owners')" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="__('Edit owner')" />

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:input wire:model="phone" :label="__('Phone')" type="tel" inputmode="tel" required dir="ltr" />
            <flux:input wire:model="username" :label="__('Username')" dir="ltr" autocapitalize="none" autocomplete="off"
                        :description="__('Optional. Leave empty to create one from the phone number.')" />

            <x-button type="submit" class="w-full">{{ __('Save') }}</x-button>
        </form>

        <form wire:submit="setPassword" class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-hairline">
            <div>
                <h2 class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Set new password') }}</h2>
                <p class="mt-1 text-[14px] leading-relaxed text-muted">{{ __('If the owner forgot their password, set a new one here and give it to them.') }}</p>
            </div>

            <flux:input wire:model="password" :label="__('New password')" type="password" viewable required autocomplete="new-password" />

            <x-button type="submit" class="w-full">{{ __('Set new password') }}</x-button>
        </form>
    </div>
</div>
