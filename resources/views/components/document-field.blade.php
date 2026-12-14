{{--
    The documents of a form (PicksDocuments): the files waiting for Save, each with a remove button, then a small
    black button to add PDFs or photos. The native file input is hidden behind it, as its text is not translated.
--}}
@props(['documents', 'label' => null, 'hint' => null, 'full' => false])

<div {{ $attributes->class('flex flex-col gap-2.5') }} data-test="document-field">
    @if ($label)
        <div>
            <p class="text-sm font-medium text-fg">{{ $label }}</p>
            @if ($hint)<p class="mt-1 text-[13px] leading-relaxed text-muted">{{ $hint }}</p>@endif
        </div>
    @endif

    @if (count($documents))
        <ul class="divide-y divide-line">
            @foreach ($documents as $i => $file)
                <li wire:key="document-{{ $file->getFilename() }}" class="flex min-h-12 items-center gap-3 py-1" data-test="waiting-document">
                    @if ($file->isPreviewable())
                        <img src="{{ $file->temporaryUrl() }}" alt="" class="size-10 shrink-0 rounded-[11px] bg-segment object-cover">
                    @else
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-[11px] bg-segment text-fg-2 dark:bg-[#262626]" aria-hidden="true"><x-icon name="note" :size="17" /></span>
                    @endif
                    <span class="min-w-0 flex-1 truncate text-[14px] font-semibold"><bdi>{{ $file->getClientOriginalName() }}</bdi></span>
                    <button type="button" wire:click="discardDocument({{ $i }})" aria-label="{{ __('Remove document') }}"
                            class="-me-2 flex size-11 shrink-0 items-center justify-center rounded-xl text-muted hover:bg-fg/5 hover:text-fg">
                        <x-icon name="close" :size="18" />
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    @unless ($full)
        <label class="inline-flex h-11 cursor-pointer items-center justify-center gap-1.5 self-start rounded-xl bg-btn px-4 text-sm font-semibold whitespace-nowrap text-btn-fg transition-[background-color,transform] duration-150 select-none hover:bg-btn-hover focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-(--focus) active:translate-y-px">
            <x-icon name="plus" :size="16" class="text-gold" />
            <span wire:loading.remove wire:target="pickedDocuments">{{ __('Add PDF or photos') }}</span>
            <span wire:loading wire:target="pickedDocuments">{{ __('Uploading…') }}</span>
            <input type="file" multiple wire:model="pickedDocuments" accept="{{ \App\Models\Attachment::ACCEPT }}" class="sr-only" aria-label="{{ __('Add PDF or photos') }}">
        </label>
    @endunless

    @foreach (array_unique([...$errors->get('pickedDocuments'), ...\Illuminate\Support\Arr::flatten($errors->get('pickedDocuments.*')), ...$errors->get('documents'), ...\Illuminate\Support\Arr::flatten($errors->get('documents.*'))]) as $message)
        <p role="alert" class="flex items-start gap-1.5 text-[13.5px] leading-[1.45] font-semibold text-owes">
            <x-icon name="alert" :size="16" class="mt-0.5" />
            <span>{{ $message }}</span>
        </p>
    @endforeach
</div>
