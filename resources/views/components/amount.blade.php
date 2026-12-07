{{--
    A big amount, its cents set smaller: "$1,240" + ".50". Latin digits, left to right, also in Arabic.
    Screen readers get the whole amount as one piece of text.
--}}
@props(['cents', 'centsClass' => null])

@php([$whole, $fraction] = \App\Support\Money::split($cents))

<span dir="ltr" {{ $attributes->class('font-latin') }}><span class="sr-only">{{ $whole.$fraction }}</span><span aria-hidden="true">{{ $whole }}<span class="{{ $centsClass }}">{{ $fraction }}</span></span></span>
