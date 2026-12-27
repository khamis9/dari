{{--
    A button for a PDF (download, print or send on WhatsApp) with its language beside it. $urls: language =>
    link; $default: the language at first (the app's; on WhatsApp the receiver's). Other attributes go to the
    button (x-button). Both links are in the page and only the chosen one shows, so Livewire keeps them current.
--}}
@props(['urls', 'default' => null])

@php($default ??= app()->getLocale())

<div x-data="{ lang: '{{ $default }}' }" {{ $attributes->only('class')->class('flex min-w-0 items-center gap-2') }} data-test="pdf-action">
    @foreach ($urls as $code => $url)
        <x-button :href="$url" :attributes="$attributes->except('class')->class('h-auto! min-h-12 min-w-0 flex-1 py-2 text-center leading-tight whitespace-normal!')"
                  x-show="lang === '{{ $code }}'" :style="$code === $default ? null : 'display: none'" data-lang="{{ $code }}">{{ $slot }}</x-button>
    @endforeach
    <x-pdf-lang model="lang" :default="$default" />
</div>
