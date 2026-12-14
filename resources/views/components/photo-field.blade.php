{{--
    One photo set of a form (announcements, maintenance): thumbnails (3 per row, each with a remove button) and a
    small black button to add more. The native file input is hidden behind it, as its text is not translated.
--}}
@props(['kind', 'label', 'saved', 'uploads', 'full' => false, 'hideLabel' => false])

<div class="flex flex-col gap-2.5" data-test="photos-{{ $kind }}">
    <p @class(['text-[14px] font-semibold', 'sr-only' => $hideLabel || $kind === 'gallery'])>{{ $label }}</p>

    @if ($saved->isNotEmpty() || count($uploads))
        <ul class="grid grid-cols-3 gap-2">
            @foreach ($saved as $photo)
                <li class="relative" wire:key="photo-{{ $photo->id }}">
                    <img src="{{ $photo->url() }}" alt="{{ $label }} {{ $loop->iteration }}" class="aspect-square w-full rounded-xl bg-segment object-cover">
                    <button type="button" wire:click="removePhoto({{ $photo->id }})" aria-label="{{ __('Remove photo') }}"
                            class="glass-thick glass-edge absolute end-1 top-1 flex size-11 items-center justify-center rounded-full text-fg">
                        <x-icon name="close" :size="18" />
                    </button>
                </li>
            @endforeach

            @foreach ($uploads as $i => $file)
                <li class="relative" wire:key="upload-{{ $kind }}-{{ $file->getFilename() }}">
                    @if ($file->isPreviewable())
                        <img src="{{ $file->temporaryUrl() }}" alt="{{ $label }} {{ $saved->count() + $i + 1 }}" class="aspect-square w-full rounded-xl bg-segment object-cover">
                    @else
                        <span class="flex aspect-square w-full items-center justify-center rounded-xl bg-segment text-muted"><x-icon name="photo" /></span>
                    @endif
                    <button type="button" wire:click="discardUpload('{{ $kind }}', {{ $i }})" aria-label="{{ __('Remove photo') }}"
                            class="glass-thick glass-edge absolute end-1 top-1 flex size-11 items-center justify-center rounded-full text-fg">
                        <x-icon name="close" :size="18" />
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    @unless ($full)
        <label class="inline-flex h-11 cursor-pointer items-center justify-center gap-1.5 self-start rounded-xl bg-btn px-4 text-sm font-semibold whitespace-nowrap text-btn-fg transition-[background-color,transform] duration-150 select-none hover:bg-btn-hover focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-(--focus) active:translate-y-px">
            <x-icon name="photo" :size="16" class="text-gold" />
            <span wire:loading.remove wire:target="picked.{{ $kind }}">{{ __('Add photos') }}</span>
            <span wire:loading wire:target="picked.{{ $kind }}">{{ __('Uploading…') }}</span>
            <input type="file" multiple wire:model="picked.{{ $kind }}" accept="image/jpeg,image/png,image/webp" class="sr-only" aria-label="{{ __('Add photos') }}: {{ $label }}">
        </label>
    @endunless

    @foreach ([...$errors->get("picked.{$kind}"), ...\Illuminate\Support\Arr::flatten($errors->get("picked.{$kind}.*")), ...\Illuminate\Support\Arr::flatten($errors->get("uploads.{$kind}.*"))] as $message)
        <p role="alert" class="flex items-start gap-1.5 text-[13.5px] leading-[1.45] font-semibold text-owes">
            <x-icon name="alert" :size="16" class="mt-0.5" />
            <span>{{ $message }}</span>
        </p>
    @endforeach
</div>
