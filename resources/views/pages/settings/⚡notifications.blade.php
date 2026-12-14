<?php

use App\Enums\AdminAlert;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Notification settings')] class extends Component {
    /** @var array<string, bool> Type => on. */
    public array $alerts = [];

    public function mount(): void
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        foreach (AdminAlert::cases() as $alert) {
            $this->alerts[$alert->value] = Auth::user()->wantsAlert($alert);
        }
    }

    /** Each switch saves by itself. What is stored is what is off. */
    public function updatedAlerts(): void
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $off = array_values(array_filter(
            array_column(AdminAlert::cases(), 'value'),
            fn (string $type): bool => ! ($this->alerts[$type] ?? true),
        ));

        Auth::user()->forceFill(['muted_alerts' => $off ?: null])->save();

        Flux::toast(variant: 'success', text: __('Saved.'));
    }
}; ?>

<div>
    @include('partials.settings-heading')

    <x-pages::settings.layout current="notifications" :heading="__('Notifications')" :subheading="__('Choose what you are notified about, in the app and on your phone.')">
        <ul class="divide-y divide-line border-t border-line">
            @foreach (AdminAlert::cases() as $alert)
                <li wire:key="alert-{{ $alert->value }}">
                    <label class="flex min-h-16 cursor-pointer items-center gap-3 py-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-[12px] bg-gold-tint text-gold-text" aria-hidden="true">
                            <x-icon :name="$alert->icon()" :size="18" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[14.5px] font-semibold">{{ $alert->label() }}</span>
                            <span class="mt-0.5 block text-[12.5px] leading-relaxed text-muted">{{ $alert->description() }}</span>
                        </span>
                        <flux:switch wire:model.live="alerts.{{ $alert->value }}" :aria-label="$alert->label()" class="dark:data-checked:bg-gold!" data-test="alert-{{ $alert->value }}" />
                    </label>
                </li>
            @endforeach
        </ul>
    </x-pages::settings.layout>
</div>
