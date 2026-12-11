{{--
    A4 PDF in the Dari design (rendered by mPDF, App\Pdf\PdfRenderer): letterhead with the full logo and the
    document's title in English and Arabic, a gold rule, and the company footer on every page.
    mPDF reads a subset of CSS: tables for layout, no flex or grid.
    $title: [English, Arabic]; $number: optional line under the title ("No. 2026/3").
--}}
@php
    use App\Pdf\Documents;
    $company = Documents::t('Lebanese United Company');
    $app = Documents::t(config('app.name'));
    $department = Documents::t('Third-party property management');
    $address = [config('building.documents.address_en'), config('building.documents.address_ar')];
    $phone = config('building.documents.phone');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
    @page { background-color: #FFFFFF; }
    body { font-family: jakarta; font-size: 10pt; color: #111111; line-height: 1.45; }
    .ar { font-family: plexarabic; direction: rtl; text-align: right; }
    .sb { font-family: jakartasb; }
    .ar.sb, .ar .sb { font-weight: bold; }
    .muted { color: #5C5C5C; }
    .gold-text { color: #6B5416; }
    .num { font-family: jakarta; direction: ltr; }
    table { border-collapse: collapse; }
    td, th { vertical-align: top; }

    .letterhead td { vertical-align: middle; }
    .doc-title-en { font-family: jakartaxb; font-size: 19pt; letter-spacing: -0.4pt; text-align: right; }
    .doc-title-ar { font-family: plexarabic; font-weight: bold; font-size: 19pt; text-align: right; line-height: 1.3; }
    .doc-no { font-size: 10pt; text-align: right; color: #5C5C5C; padding-top: 2mm; }
    .doc-no b { color: #111111; }
    .rule { height: 1.2mm; background-color: #C39A35; margin: 5mm 0 6mm; }

    .label-en { font-size: 8.5pt; color: #5C5C5C; text-transform: uppercase; letter-spacing: 0.4pt; }
    .label-ar { font-family: plexarabic; font-size: 9.5pt; color: #5C5C5C; text-align: right; direction: rtl; }

    .footer td { font-size: 8pt; color: #5C5C5C; vertical-align: top; }
    .footer .name { color: #111111; font-family: jakartasb; font-size: 8.5pt; }
    .footer .name-ar { color: #111111; font-weight: bold; font-size: 9pt; }
</style>
</head>
<body>

<htmlpagefooter name="dari-footer">
    <div style="border-top: 0.3mm solid #E7E6E1; padding-top: 2.5mm;">
        <table class="footer" width="100%">
            <tr>
                <td width="42%">
                    <span class="name">{{ $company[0] }}</span> · {{ $app[0] }}<br>
                    {{ $department[0] }}@if ($address[0])<br>{{ $address[0] }}@endif
                </td>
                <td width="16%" style="text-align: center;">
                    @if ($phone)<span class="num" style="color: #111111;">{{ $phone }}</span><br>@endif
                    <span class="num">{PAGENO} / {nbpg}</span>
                </td>
                <td width="42%" class="ar" dir="rtl">
                    <span class="name-ar">{{ $company[1] }}</span> · {{ $app[1] }}<br>
                    {{ $department[1] }}@if ($address[1])<br>{{ $address[1] }}@endif
                </td>
            </tr>
        </table>
    </div>
</htmlpagefooter>
<sethtmlpagefooter name="dari-footer" value="on" />

<table class="letterhead" width="100%">
    <tr>
        <td width="50%">
            <img src="{{ public_path('brand/dari/dari-logo-full.svg') }}" width="58mm" alt="{{ $app[0] }}">
        </td>
        <td width="50%" style="text-align: right;">
            <div class="doc-title-ar" dir="rtl">{{ $title[1] }}</div>
            <div class="doc-title-en">{{ $title[0] }}</div>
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
