<?php

use App\Enums\Role;
use App\Livewire\Concerns\ManagesAccountAccess;
use App\Models\User;
use App\Support\AccountSetup;
use App\Support\WhatsApp;
use App\Validation\ClientRules;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Admin')] class extends Component {
    use ManagesAccountAccess;

    public ?User $admin = null;

    public string $name = '';
    public string $phone = '';
    public string $username = '';

    public bool $lastAdminBlocked = false;

    public function mount(?User $admin = null): void
    {
        if ($admin?->exists) {
            // Only admin accounts (404 for an owner id).
            $this->authorize('manageAdmin', $admin);

            $this->admin = $admin;
            $this->name = $admin->name;
            $this->phone = User::editablePhone($admin->phone);
            $this->username = $admin->username;

            $this->takeFlashedInvite();
        }
    }

    protected function accountUser(): User
    {
        return $this->admin;
    }

    protected function authorizeAccountAccess(): void
    {
        abort_unless($this->admin !== null, 404);
        $this->authorize('manageAdmin', $this->admin);
        // Your own password is changed in Settings > Security; a deactivated admin gets no links.
        abort_if($this->admin->is(Auth::user()) || $this->admin->isDeactivated(), 403);
    }

    public function save(): void
    {
        $this->admin ? $this->authorize('manageAdmin', $this->admin) : abort_unless(Auth::user()->isAdmin(), 403);

        $this->username = Str::lower(trim(User::toLatinDigits($this->username)));

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ClientRules::phone($this->admin?->id),
            'username' => ClientRules::username($this->admin?->id),
        ], ClientRules::messages(), [
            'name' => __('Name'),
            'phone' => __('Phone'),
            'username' => __('Username'),
        ]);

        if ($this->username === '') {
            $this->username = User::uniqueUsernameFromPhone($this->phone, $this->admin?->id);
        }

        if ($this->admin !== null) {
            $this->admin->update(['name' => trim($this->name), 'phone' => $this->phone, 'username' => $this->username]);
            $this->phone = User::editablePhone($this->admin->phone);

            Flux::toast(variant: 'success', text: __('Admin saved.'));

            return;
        }

        // No password: the new admin creates their own from the setup link sent on WhatsApp.
        $admin = new User(['name' => trim($this->name), 'phone' => $this->phone, 'username' => $this->username, 'password' => Str::random(64)]);
        $admin->role = Role::Admin;
        $admin->save();

        session()->flash('setup_link.'.$admin->id, AccountSetup::newLink($admin));

        $this->redirectRoute('admin.admins.edit', $admin, navigate: true);
    }

    /**
     * Access comes back with a new setup link: they create a new password from it.
     */
    public function reactivate(): void
    {
        abort_unless($this->admin !== null, 404);
        $this->authorize('manageAdmin', $this->admin);

        $link = DB::transaction(function (): ?string {
            $admin = User::whereKey($this->admin->id)->lockForUpdate()->firstOrFail();

            // Already active (reactivated in another tab): leave their password alone.
            if (! $admin->isDeactivated()) {
                return null;
            }

            $admin->forceFill(['deactivated_at' => null])->save();

            return AccountSetup::newLink($admin);
        });

        $this->admin->refresh();

        if ($link !== null) {
            $this->inviteUrl = WhatsApp::inviteUrl($this->admin, $link);

            Flux::toast(variant: 'success', text: __('Admin reactivated. Send them the new setup link.'));
        }
    }

    public function deactivate(): void
    {
        abort_unless($this->admin !== null, 404);
        $this->authorize('manageAdmin', $this->admin);

        Flux::modal('deactivate-admin')->close();

        $deactivated = DB::transaction(function (): bool {
            $admin = User::whereKey($this->admin->id)->lockForUpdate()->firstOrFail();

            if ($admin->isDeactivated()) {
                return true;
            }

            // The last active admin stays: someone must be able to manage the buildings.
            $othersActive = User::where('role', Role::Admin)->whereNull('deactivated_at')->whereKeyNot($admin->id)->lockForUpdate()->count();
            if ($othersActive === 0) {
                return false;
            }

            AccountSetup::deactivate($admin);

            return true;
        });

        if (! $deactivated) {
            $this->lastAdminBlocked = true;

            return;
        }

        if ($this->admin->is(Auth::user())) {
            Auth::guard('web')->logout();
            session()->invalidate();
            session()->regenerateToken();

            $this->redirectRoute('login');

            return;
        }

        $this->admin->refresh();
        $this->reset('inviteUrl', 'temporaryPassword');

        Flux::toast(variant: 'success', text: __('Admin deactivated.'));
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.admins.index')" :label="__('Admins')"
               :crumbs="[[__('Settings'), route('profile.edit')], [__('Admins'), route('admin.admins.index')], [$admin ? __('Edit admin') : __('Add admin'), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$admin ? __('Edit admin') : __('Add admin')" />

        @if ($lastAdminBlocked)
            <x-notice :heading="__('This admin cannot be deactivated.')">
                {{ __('They are the last active admin. Add another admin first.') }}
            </x-notice>
        @endif

        @if ($admin?->isDeactivated())
            <x-notice :heading="__('This admin is deactivated.')">
                {{ __('They can no longer log in.') }}
            </x-notice>

            <div class="flex flex-col gap-2">
                <x-button icon="key" wire:click="reactivate" class="w-full" data-test="reactivate">{{ __('Reactivate admin') }}</x-button>
                <p class="px-1 text-[13.5px] leading-relaxed text-muted">{{ __('Restores their access. You then send them a new setup link to create a new password.') }}</p>
            </div>
        @endif

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <flux:input wire:model="name" :label="__('Name')" required autocomplete="off" />
            <flux:input wire:model="phone" :label="__('Phone')" type="tel" inputmode="tel" required dir="ltr" autocomplete="off"
                        :description="__('Lebanese number, or international with + and country code')" />
            <flux:input wire:model="username" :label="__('Username')" dir="ltr" autocapitalize="none" autocomplete="off"
                        :description="__('Optional. Leave empty to create one from the phone number.')" />

            @unless ($admin)
                <p class="text-[13.5px] leading-relaxed text-muted">{{ __('After saving, send them an invite on WhatsApp to create their own password.') }}</p>
            @endunless

            <x-button type="submit" class="w-full">{{ __('Save') }}</x-button>
        </form>

        @if ($admin && ! $admin->isDeactivated())
            @if ($admin->is(auth()->user()))
                <p class="px-1 text-[14px] leading-relaxed text-muted">
                    {{ __('This is you. Change your own password in') }}
                    <a href="{{ route('security.edit') }}" wire:navigate class="font-semibold text-fg underline underline-offset-2">{{ __('Security') }}</a>.
                </p>
            @else
                <x-account-access :user="$admin" :invite-url="$inviteUrl" :temporary-password="$temporaryPassword" />
            @endif

            <div class="flex justify-center">
                <flux:modal.trigger name="deactivate-admin">
                    <x-button variant="link" icon="ban" data-test="deactivate-trigger">{{ __('Deactivate admin') }}</x-button>
                </flux:modal.trigger>
            </div>

            <flux:modal name="deactivate-admin" :closable="false" class="w-[calc(100vw-2.5rem)] max-w-sm">
                <div class="flex flex-col gap-5 leading-[normal]">
                    <div class="flex flex-col gap-2 pt-1.5">
                        <h2 class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Deactivate this admin?') }}</h2>
                        <p class="text-[14px] leading-relaxed text-muted">
                            {{ $admin->is(auth()->user()) ? __('You will be logged out and can no longer log in.') : __('They are logged out and can no longer log in.') }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <flux:modal.close>
                            <x-button variant="link">{{ __('Cancel') }}</x-button>
                        </flux:modal.close>
                        <x-button icon="ban" wire:click="deactivate" class="flex-1" data-test="deactivate-confirm">{{ __('Deactivate') }}</x-button>
                    </div>
                </div>
            </flux:modal>
        @endif
    </div>
</div>
