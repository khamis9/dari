{{--
    "Create your password": from the one-time setup link, or right after logging in with a temporary
    password. $state: valid (the form), expired or used (ask the manager for a new link).
--}}
<x-layouts::auth :title="__('Create your password')">
    <div class="flex flex-col gap-6">
        @if ($state === 'valid')
            <x-auth-header :title="__('Create your password')"
                           :description="__('Hello :name. Choose a password only you know. You will log in with your phone number and this password.', ['name' => $user->firstName()])" />

            <form method="POST" action="{{ $action }}" class="flex flex-col gap-6">
                @csrf

                <flux:input
                    name="password"
                    :label="__('New password')"
                    :description="__('At least 8 characters.')"
                    type="password"
                    required
                    minlength="8"
                    autofocus
                    autocomplete="new-password"
                    viewable
                />

                <x-button type="submit" size="lg" class="w-full" data-test="create-password-button">{{ __('Save and log in') }}</x-button>
            </form>

            @auth
                <form method="POST" action="{{ route('logout') }}" class="flex justify-center">
                    @csrf
                    <x-button type="submit" variant="link" size="sm" icon="logout">{{ __('Log out') }}</x-button>
                </form>
            @endauth
        @else
            <x-auth-header :title="__('This link no longer works')"
                           :description="$state === 'expired'
                               ? __('This link has expired. Ask the building manager to send you a new one.')
                               : __('This link was already used or replaced by a newer one. Ask the building manager to send you a new one.')" />

            <x-button :href="route('login')" variant="link" class="w-full">{{ __('Go to log in') }}</x-button>
        @endif
    </div>
</x-layouts::auth>
