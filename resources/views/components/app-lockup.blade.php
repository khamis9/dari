{{--
    The Dari lockup (house, name under the gold curve) in the header and sidebar: the English or Arabic file by app locale,
    the -light file on light backgrounds and the -dark file in dark mode. The SVGs are nearly square (449 x 450).
--}}
@php($lang = app()->getLocale() === 'ar' ? 'ar' : 'en')
@php($alt = $lang === 'ar' ? 'داري' : 'Dari')
<span {{ $attributes->class('relative inline-block shrink-0') }}>
    <img src="/brand/dari/dari-lockup-{{ $lang }}-light.svg" alt="{{ $alt }}" width="449" height="450" class="size-full object-contain dark:hidden">
    <img src="/brand/dari/dari-lockup-{{ $lang }}-dark.svg" alt="{{ $alt }}" width="449" height="450" class="hidden size-full object-contain dark:block">
</span>
