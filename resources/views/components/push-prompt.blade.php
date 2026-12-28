{{--
    Admin, client, tenant and building contact homes: offer phone notifications (resources/js/push.js decides what shows).
    - "Turn on notifications": permission is asked only on tap; hidden once subscribed, or if notifications were blocked.
    - iPhone/iPad Safari, not installed: push only works from the Home Screen, so it explains how to add it first.
    Nothing shows without VAPID keys or on browsers without push.
--}}
@if (\App\Notifications\AppNotification::pushIsConfigured())
    <div x-data="pushPrompt(@js([
            'key' => config('webpush.vapid.public_key'),
            'url' => route(auth()->user()->isAdmin() ? 'admin.push-subscriptions.store' : 'client.push-subscriptions.store'),
            'csrf' => csrf_token(),
         ]))"
         x-show="state !== 'hidden'" x-cloak data-test="push-prompt"
         {{ $attributes->class('flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 leading-[normal] shadow-hairline') }}>
        <div class="flex items-start gap-3">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-[13px] bg-gold-tint text-gold-text" aria-hidden="true">
                <x-icon name="bell" />
            </span>
            <div class="min-w-0">
                <p class="text-[15px] font-bold">{{ match (true) {
                    auth()->user()?->isAdmin() => __('Get notified about new requests, payments, overdue rent and renewals'),
                    auth()->user()?->isTenant() => __('Get notified when rent is due and when your lease renews'),
                    auth()->user()?->isConcierge(), auth()->user()?->isUnionResponsible() => __('Get notified when your maintenance requests move forward'),
                    default => __('Get notified about new expenses, announcements and your monthly balance'),
                } }}</p>

                <p x-show="state === 'ios'" class="mt-1 text-[14px] leading-relaxed text-fg-2">
                    {{ __('On iPhone, notifications only work from the Home Screen. Tap') }}
                    <x-icon name="share" :size="16" class="inline-block align-[-3px]" /><span class="sr-only">{{ __('Share') }}</span>
                    {{ __('then “Add to Home Screen”, and open the app from there.') }}
                </p>

                <p x-show="state === 'error'" role="alert" class="mt-1 flex gap-1.5 text-[13.5px] font-semibold text-owes">
                    <x-icon name="alert" :size="16" class="mt-px" />
                    {{ __('Notifications could not be turned on. Try again.') }}
                </p>
            </div>
        </div>

        <x-button x-show="state === 'enable' || state === 'error'" x-on:click="enable" x-bind:disabled="busy" icon="bell" class="w-full" data-test="push-enable">
            {{ __('Turn on notifications') }}
        </x-button>
    </div>
@endif
