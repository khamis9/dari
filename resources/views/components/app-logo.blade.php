@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand :name="__('Building Manager')" {{ $attributes->class('[&_[data-flux-brand-name]]:font-heading') }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-lg bg-caramel-soft text-caramel-ink">
            <x-app-logo-icon class="size-5 fill-current" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="__('Building Manager')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-lg bg-caramel-soft text-caramel-ink">
            <x-app-logo-icon class="size-5 fill-current" />
        </x-slot>
    </flux:brand>
@endif
