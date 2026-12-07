<x-layouts::app :title="__('My apartments')">
    <flux:heading size="xl" level="1">{{ __('My apartments') }}</flux:heading>
    <flux:text class="mt-2">{{ __('Welcome, :name', ['name' => auth()->user()->name]) }}</flux:text>
</x-layouts::app>
