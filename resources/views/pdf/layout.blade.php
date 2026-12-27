{{--
    A4 PDF in the Dari design (rendered by mPDF, App\Pdf\PdfRenderer): letterhead with the logo and the
    document's title, a gold rule, and the company footer on every page. One language, the app's current one:
    Arabic is right to left (its tables too).
    mPDF reads a subset of CSS: tables for layout, no flex or grid.
    $title; $number: optional line under it ("No. 2026/3").
--}}
@php
    $rtl = \App\Support\Locales::isRtl();
    $lang = app()->getLocale() === 'ar' ? 'ar' : 'en';
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $address = config('building.documents.address_'.$lang);
    $phone = config('building.documents.phone');
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<style>
    @page { background-color: #FFFFFF; }
    body { font-family: {{ $rtl ? 'plexarabic' : 'jakarta' }}; font-size: 10pt; color: #111111; line-height: 1.45; }
    .muted { color: #5C5C5C; }
    .gold-text { color: #6B5416; }
    .num { font-family: jakarta; direction: ltr; }
    table { border-collapse: collapse; }
    td, th { vertical-align: top; text-align: {{ $start }}; }

    .letterhead td { vertical-align: middle; }
    .doc-title { font-size: 19pt; text-align: {{ $end }}; line-height: 1.3; {!! $rtl ? 'font-weight: bold;' : 'font-family: jakartaxb; letter-spacing: -0.4pt;' !!} }
    .doc-no { font-size: 10pt; text-align: {{ $end }}; color: #5C5C5C; padding-top: 2mm; }
    .rule { height: 1.2mm; background-color: #C39A35; margin: 5mm 0 6mm; }

    .label { font-size: {{ $rtl ? '9.5pt' : '8.5pt' }}; color: #5C5C5C; {!! $rtl ? '' : 'text-transform: uppercase; letter-spacing: 0.4pt;' !!} }
    .strong { {!! $rtl ? 'font-weight: bold;' : 'font-family: jakartasb;' !!} }

    .footer td { font-size: 8pt; color: #5C5C5C; vertical-align: top; }
    .footer .name { color: #111111; font-size: 8.5pt; {!! $rtl ? 'font-weight: bold;' : 'font-family: jakartasb;' !!} }
</style>
</head>
<body>

<htmlpagefooter name="dari-footer">
    <div style="border-top: 0.3mm solid #E7E6E1; padding-top: 2.5mm;">
        <table class="footer" width="100%">
            <tr>
                <td width="70%" style="text-align: {{ $start }};">
                    <span class="name">{{ __('Lebanese United Company') }}</span> · {{ __(config('app.name')) }}<br>
                    {{ __('Third-party property management') }}@if ($address)<br>{{ $address }}@endif
                </td>
                <td width="30%" style="text-align: {{ $end }};">
                    @if ($phone)<span class="num" style="color: #111111;">{{ \App\Pdf\Documents::ltr($phone) }}</span><br>@endif
                    <span class="num">{{ \App\Pdf\Documents::ltr('{PAGENO} / {nbpg}') }}</span>
                </td>
            </tr>
        </table>
    </div>
</htmlpagefooter>
<sethtmlpagefooter name="dari-footer" value="on" />

<table class="letterhead" width="100%">
    <tr>
        <td width="50%" style="text-align: {{ $start }};">
            <img src="{{ public_path('brand/dari/dari-lockup-'.$lang.'-light.svg') }}" width="30mm" alt="{{ __(config('app.name')) }}">
        </td>
        <td width="50%" style="text-align: {{ $end }};">
            <div class="doc-title">{{ $title }}</div>
            @isset($number)
                <div class="doc-no">{!! $number !!}</div>
            @endisset
        </td>
    </tr>
</table>
<div class="rule"></div>

@yield('content')

</body>
</html>
