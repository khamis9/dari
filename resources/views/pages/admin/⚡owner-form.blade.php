<?php

use App\Livewire\Concerns\ManagesAccountAccess;
use App\Models\Announcement;
use App\Models\User;
use App\Validation\OwnerRules;
use Flux\Flux;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Owner')] class extends Component {
    use ManagesAccountAccess;

    public User $owner;

    public string $name = '';
    public string $phone = '';
    public string $username = '';

    public function mount(User $owner): void
    {
        // Only owner accounts (404 for the admin account or any other id).
        $this->authorize('update', $owner);

        $this->owner = $owner;
        $this->name = $owner->name;
        $this->phone = User::editablePhone($owner->phone);
        $this->username = $owner->username;

        $this->takeFlashedInvite();
    }

    /** Personal announcements: only this owner sees them. */
    #[Computed]
    public function announcements()
    {
        return Announcement::where('owner_id', $this->owner->id)->withCount('photos')->orderByDesc('announcement_date')->orderByDesc('id')->get();
    }

    protected function accountUser(): User
    {
        return $this->owner;
    }

    protected function authorizeAccountAccess(): void
    {
        $this->authorize('update', $this->owner);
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

        $this->phone = User::editablePhone($this->owner->phone);

        Flux::toast(variant: 'success', text: __('Owner saved.'));
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.owners.index')" :label="__('Owners')"
               :crumbs="[[__('Owners'), route('admin.owners.index')], [$owner->name, null]]" />

    {{-- From 1280px: the owner's details and account beside their personal announcements. Below, one column. --}}
    <div class="flex flex-col gap-5 pt-1 lg:pt-0 xl:grid xl:grid-cols-[minmax(0,1fr)_minmax(0,1.25fr)] xl:items-start xl:gap-6">
        <div class="contents xl:flex xl:flex-col xl:gap-5">
        <x-page-header :title="__('Edit owner')" />

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:input wire:model="phone" :label="__('Phone')" type="tel" inputmode="tel" required dir="ltr"
                        :description="__('Lebanese number, or international with + and country code')" />
            <flux:input wire:model="username" :label="__('Username')" dir="ltr" autocapitalize="none" autocomplete="off"
                        :description="__('Optional. Leave empty to create one from the phone number.')" />

            <x-button type="submit" class="w-full">{{ __('Save') }}</x-button>
        </form>

        <x-account-access :user="$owner" :invite-url="$inviteUrl" :temporary-password="$temporaryPassword" />
        </div>

        {{-- Desktop: the heading and Add level with the page title, the list level with the form. --}}
        <section class="flex flex-col gap-3 lg:grid lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center lg:gap-x-4" aria-labelledby="personal-announcements">
            <div>
                <h2 id="personal-announcements" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Personal announcements') }}</h2>
                <p class="mt-1 text-[14px] text-muted">{{ __('Only this owner sees them.') }}</p>
            </div>
            <x-button icon="plus" :href="route('admin.owners.announcements.create', $owner)" class="w-full lg:w-auto">{{ __('Add announcement') }}</x-button>
            <div class="lg:col-span-2 lg:mt-px">
                <x-announcement-list :announcements="$this->announcements" />
            </div>
        </section>
    </div>
</div>
