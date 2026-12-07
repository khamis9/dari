<?php

use Livewire\Component;
use Livewire\Attributes\Title;

new #[Title('Appearance settings')] class extends Component {
    //
}; ?>

<div>
    @include('partials.settings-heading')

    <x-pages::settings.layout current="appearance" :heading="__('Appearance')" :subheading="__('Update the appearance settings for your account')">
        {{-- Same setting as the header's theme button (Flux appearance): Auto follows the phone. --}}
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance" :label="__('Theme')">
            <flux:radio value="light">
                <x-slot:icon><x-icon name="sun" :size="16" /></x-slot:icon>
                {{ __('Light') }}
            </flux:radio>
            <flux:radio value="dark">
                <x-slot:icon><x-icon name="moon" :size="16" /></x-slot:icon>
                {{ __('Dark') }}
            </flux:radio>
            <flux:radio value="system">
                <x-slot:icon><x-icon name="auto" :size="16" /></x-slot:icon>
                {{ __('Auto') }}
            </flux:radio>
        </flux:radio.group>
    </x-pages::settings.layout>
</div>
