{{--
    "EN | ع": which language the PDF links beside it use. $model is the Alpine variable it sets (on a parent
    element); $default the one chosen at first.
--}}
@props(['model' => 'pdfLang', 'default' => null])

@php($default ??= app()->getLocale())

<div role="group" aria-label="{{ __('PDF language') }}" {{ $attributes->class('flex shrink-0 items-center gap-0.5 rounded-xl bg-segment p-0.5') }} data-test="pdf-lang">
    @foreach (\App\Support\Locales::SUPPORTED as $code => $name)
        <button type="button" lang="{{ $code }}" title="{{ $name }}" aria-label="{{ $name }}" data-lang="{{ $code }}"
                x-on:click="{{ $model }} = '{{ $code }}'" aria-pressed="{{ $code === $default ? 'true' : 'false' }}" x-bind:aria-pressed="{{ $model }} === '{{ $code }}'"
                class="h-10 min-w-10 rounded-[10px] px-2 text-[13px] font-semibold text-muted transition-colors hover:text-fg aria-pressed:bg-ink aria-pressed:font-bold aria-pressed:text-gold">{{ \App\Support\Locales::short($code) }}</button>
    @endforeach
</div>
