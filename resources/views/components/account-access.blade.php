{{--
    Login access for a client, concierge or admin (pages using App\Livewire\Concerns\ManagesAccountAccess).
    Nobody but the user knows their password: the manager sends a one-time setup link on WhatsApp,
    or, without WhatsApp, a temporary password shown once that must be replaced at first login.
--}}
@props(['user', 'inviteUrl' => null, 'temporaryPassword' => null])

<section class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-hairline" aria-labelledby="account-access">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 id="account-access" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Login access') }}</h2>
            <p class="mt-1 text-[14px] leading-relaxed text-muted">
                {{ $user->accountStatus() === 'invited'
                    ? __('Has not created a password yet.')
                    : __('Only they know their password. If they forgot it, send a new setup link.') }}
            </p>
        </div>
        <x-account-status :user="$user" />
    </div>

    @if ($inviteUrl)
        <div class="flex flex-col gap-3 rounded-[18px] bg-ok-tint p-4" data-test="invite-ready">
            <p class="text-[14px] leading-relaxed text-fg">
                {{ __('Setup link ready. It works once and expires in :days days.', ['days' => \App\Support\AccountSetup::LINK_DAYS]) }}
            </p>
            <x-button icon="whatsapp" :href="$inviteUrl" target="_blank" rel="noopener" class="w-full" data-test="send-invite">{{ __('Send invite on WhatsApp') }}</x-button>
        </div>
    @endif

    @if ($temporaryPassword)
        <div class="flex flex-col gap-2 rounded-[18px] bg-gold-tint p-4" data-test="temporary-password">
            <p class="text-[13px] font-semibold text-fg-2">{{ __('Temporary password') }}</p>
            <p class="font-latin text-[24px] font-bold tracking-[2px] select-all" dir="ltr">{{ $temporaryPassword }}</p>
            <p class="text-[13.5px] leading-relaxed text-fg-2">{{ __('Shown only once. Give it to them yourself; right after logging in they must create their own password.') }}</p>
        </div>
    @endif

    @if ($user->accountStatus() === 'invited')
        <x-button icon="share" wire:click="sendSetupLink" class="w-full" data-test="send-setup-link">{{ __('Send new setup link') }}</x-button>
    @else
        <x-button icon="share" wire:click="sendSetupLink" class="w-full" data-test="send-setup-link"
                  wire:confirm="{{ __('Send a new setup link? Their current password and older links stop working and they are logged out.') }}">
            {{ __('Send new setup link') }}
        </x-button>
    @endif

    <x-button variant="link" icon="key" size="sm" wire:click="createTemporaryPassword" class="w-full" data-test="create-temporary-password"
              wire:confirm="{{ __('Create a temporary password instead? Setup links and the current password stop working and they are logged out.') }}">
        {{ __('No WhatsApp? Create a temporary password') }}
    </x-button>
</section>
