{{--
    Documents as rows: a PDF or photo icon, the file's name, its size and the day it was added. Each opens in a
    new tab. $removable: with a button that calls the component's removeAttachment().
--}}
@props(['attachments', 'removable' => false])

<ul {{ $attributes->class('divide-y divide-line') }} data-test="attachments">
    @foreach ($attachments as $attachment)
        <li wire:key="attachment-{{ $attachment->id }}" class="flex items-center gap-1">
            <a href="{{ $attachment->url() }}" target="_blank" rel="noopener" class="pressable flex min-h-12 min-w-0 flex-1 items-center gap-3 py-2.5" data-test="attachment">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-[11px] bg-segment text-fg-2 dark:bg-[#262626]" aria-hidden="true">
                    <x-icon :name="$attachment->isPdf() ? 'note' : 'photo'" :size="17" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[14px] font-semibold"><bdi>{{ $attachment->name }}</bdi></span>
                    <span class="mt-0.5 block text-[12.5px] text-muted"><bdi dir="ltr">{{ $attachment->displaySize() }}</bdi> · {{ $attachment->created_at->timezone('Asia/Beirut')->translatedFormat('j M Y') }}</span>
                </span>
            </a>
            @if ($removable)
                <button type="button" wire:click="removeAttachment({{ $attachment->id }})" wire:confirm="{{ __('Delete this document?') }}" data-test="remove-attachment"
                        aria-label="{{ __('Delete :name', ['name' => $attachment->name]) }}"
                        class="-me-2 flex size-11 shrink-0 items-center justify-center rounded-xl text-muted transition-colors hover:bg-fg/5 hover:text-fg">
                    <x-icon name="trash" :size="18" />
                </button>
            @endif
        </li>
    @endforeach
</ul>
