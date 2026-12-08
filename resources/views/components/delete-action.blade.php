{{--
    A quiet "Delete …" text link under a form that asks first in a modal. The confirm button
    calls the page's delete(). Ink text, black confirm: red is kept for balances (DESIGN.md).
    The modal's close button is drawn here, like the header's icon buttons, instead of Flux's.
--}}
@props(['name', 'label', 'heading', 'text'])

<div class="flex justify-center">
    <flux:modal.trigger :name="$name">
        <x-button variant="link" icon="trash" data-test="delete-trigger">{{ $label }}</x-button>
    </flux:modal.trigger>
</div>

<flux:modal :name="$name" :closable="false" class="w-[calc(100vw-2.5rem)] max-w-sm">
    <div class="flex flex-col gap-5 leading-[normal]">
        <div class="flex items-start gap-2">
            <div class="flex min-w-0 flex-1 flex-col gap-2 pt-1.5">
                <h2 class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ $heading }}</h2>
                <p class="text-[14px] leading-relaxed text-muted">{{ $text }}</p>
            </div>
            <flux:modal.close>
                <button type="button" aria-label="{{ __('Close') }}"
                        class="-me-2.5 -mt-2.5 flex size-11 shrink-0 items-center justify-center rounded-xl text-muted transition-colors hover:bg-fg/5 hover:text-fg">
                    <x-icon name="close" :size="20" />
                </button>
            </flux:modal.close>
        </div>
        <div class="flex items-center gap-2">
            <flux:modal.close>
                <x-button variant="link">{{ __('Cancel') }}</x-button>
            </flux:modal.close>
            <x-button icon="trash" wire:click="delete" class="flex-1">{{ __('Delete') }}</x-button>
        </div>
    </div>
</flux:modal>
