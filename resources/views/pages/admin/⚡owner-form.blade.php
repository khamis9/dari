<?php

use App\Concerns\OwnerValidationRules;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Owner')] class extends Component {
    use OwnerValidationRules;

    public User $owner;

    public string $name = '';
    public string $phone = '';
    public string $username = '';
    public string $password = '';

    public function mount(User $owner): void
    {
        abort_unless($owner->isOwner(), 404);

        $this->owner = $owner;
        $this->name = $owner->name;
        $this->phone = $owner->phone;
        $this->username = $owner->username;
    }

    public function save(): void
    {
        $this->username = Str::lower(trim(User::toLatinDigits($this->username)));

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => $this->ownerPhoneRules($this->owner->id),
            'username' => $this->ownerUsernameRules($this->owner->id),
        ], $this->ownerValidationMessages(), [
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
     * Forgotten passwords: the manager sets a new one and tells the owner.
     */
    public function setPassword(): void
    {
        $this->validate(['password' => $this->ownerPasswordRules()]);

        $this->owner->update(['password' => $this->password]);
        $this->reset('password');

        Flux::toast(variant: 'success', text: __('New password set. Tell the owner.'));
    }
}; ?>

<section class="mx-auto w-full max-w-xl space-y-6">
    <div class="flex items-center justify-between gap-3">
        <flux:button variant="subtle" icon="chevron-left" class="-ms-3 rtl:[&_svg]:-scale-x-100" :href="route('admin.owners.index')" wire:navigate>
            {{ __('Owners') }}
        </flux:button>
    </div>

    <flux:heading size="xl" level="1" class="text-2xl! font-semibold wrap-anywhere">{{ __('Edit owner') }}</flux:heading>

    <form wire:submit="save" class="surface-card space-y-5 p-4">
        <flux:input wire:model="name" :label="__('Name')" required dir="auto" />
        <flux:input wire:model="phone" :label="__('Phone')" type="tel" inputmode="tel" required dir="ltr" />
        <flux:input wire:model="username" :label="__('Username')" dir="ltr" autocapitalize="none" autocomplete="off"
                    :description="__('Optional. Leave empty to create one from the phone number.')" />

        <flux:button type="submit" variant="primary" class="w-full">{{ __('Save') }}</flux:button>
    </form>

    <form wire:submit="setPassword" class="surface-card space-y-4 p-4">
        <div class="space-y-1">
            <flux:heading size="lg" level="2">{{ __('Set new password') }}</flux:heading>
            <flux:text>{{ __('If the owner forgot their password, set a new one here and give it to them.') }}</flux:text>
        </div>

        <flux:input wire:model="password" :label="__('New password')" type="password" viewable required autocomplete="new-password" />

        <flux:button type="submit" class="w-full">{{ __('Set new password') }}</flux:button>
    </form>
</section>
