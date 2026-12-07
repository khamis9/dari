{{--
    A quiet "Delete …" text link under a form that asks first in a modal. The confirm button
    calls the page's delete(). Ink text, black confirm: red is kept for balances (DESIGN.md).
--}}
@props(['name', 'label', 'heading', 'text'])

<div class="flex justify-center">
    <flux:modal.trigger :name="$name">
        <x-button variant="link" icon="trash" data-test="delete-trigger">{{ $label }}</x-button>
    </flux:modal.trigger>
</div>

<flux:modal :name="$name" class="w-[calc(100vw-2.5rem)] max-w-sm">
    <div class="flex flex-col gap-6 leading-[normal]">
        <div class="flex flex-col gap-2 pe-8">
            <h2 class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ $heading }}</h2>
            <p class="text-[14px] leading-relaxed text-muted">{{ $text }}</p>
        </div>
        <div class="flex items-center gap-3">
            <flux:modal.close>
                <x-button variant="link">{{ __('Cancel') }}</x-button>
            </flux:modal.close>
            <x-button wire:click="delete" class="flex-1">{{ __('Delete') }}</x-button>
        </div>
    </div>
</flux:modal>
