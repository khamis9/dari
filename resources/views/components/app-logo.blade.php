@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand :name="__('Building Manager')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-lg bg-brand-700 text-white shadow-xs dark:bg-brand-800">
            <x-app-logo-icon class="size-5 fill-current" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="__('Building Manager')" {{ $attributes->class('font-semibold') }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-lg bg-brand-700 text-white shadow-xs dark:bg-white/15">
            <x-app-logo-icon class="size-5 fill-current" />
        </x-slot>
    </flux:brand>
@endif
