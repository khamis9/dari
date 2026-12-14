{{--
    An announcement's photos: swipe through them in the page, tap one to see it full screen (and
    keep swiping there). Scroll snapping does the swiping, so it follows the reading direction.
--}}
@props(['photos'])

@php($total = $photos->count())

<div x-data="photoGallery" class="min-w-0" data-test="gallery">
    <div class="relative">
        <div x-ref="strip" x-on:scroll.passive="index = at($refs.strip)"
             class="flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain rounded-[22px] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach ($photos->values() as $i => $photo)
                <button type="button" x-on:click="open({{ $i }})" class="w-full shrink-0 snap-center snap-always"
                        aria-label="{{ __('Open photo :number of :total full screen', ['number' => $i + 1, 'total' => $total]) }}">
                    <img src="{{ $photo->url() }}" alt="" @if ($i > 0) loading="lazy" @endif class="aspect-[4/3] w-full bg-segment object-cover">
                </button>
            @endforeach
        </div>

        @if ($total > 1)
            <p class="pointer-events-none absolute end-3 bottom-3 rounded-full bg-black/65 px-2.5 py-1 font-latin text-[12.5px] font-bold text-white" dir="ltr" aria-hidden="true">
                <span x-text="index + 1">1</span> / {{ $total }}
            </p>
        @endif
    </div>

    <dialog x-ref="viewer" x-on:close="closed()" x-on:keydown.left.prevent="step(-1)" x-on:keydown.right.prevent="step(1)"
            aria-label="{{ __('Photos') }}" data-test="viewer" data-motion="fade"
            class="m-0 h-dvh max-h-none w-screen max-w-none bg-black p-0 text-white">
        <div x-ref="full" x-on:scroll.passive="if ($refs.viewer.open) index = at($refs.full)"
             class="flex h-full snap-x snap-mandatory overflow-x-auto overscroll-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach ($photos->values() as $i => $photo)
                <div class="flex h-full w-full shrink-0 snap-center snap-always items-center justify-center">
                    <img src="{{ $photo->url() }}" alt="{{ __('Photo :number of :total', ['number' => $i + 1, 'total' => $total]) }}" loading="lazy" class="max-h-full max-w-full object-contain">
                </div>
            @endforeach
        </div>

        <button type="button" x-on:click="$refs.viewer.close()" aria-label="{{ __('Close') }}" autofocus
                class="absolute end-3 top-[max(12px,env(safe-area-inset-top))] flex size-11 items-center justify-center rounded-full bg-white/15 text-white backdrop-blur">
            <x-icon name="close" :size="22" />
        </button>

        @if ($total > 1)
            <p class="pointer-events-none absolute inset-x-0 bottom-[max(16px,env(safe-area-inset-bottom))] text-center font-latin text-[14px] font-bold" dir="ltr" aria-live="polite">
                <span x-text="index + 1">1</span> / {{ $total }}
            </p>
        @endif
    </dialog>
</div>
