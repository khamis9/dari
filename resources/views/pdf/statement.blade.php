{{--
    Account statement for one property or for all of a client's properties, English and Arabic side by side:
    the period, the opening balance, every charge and payment with the running balance, the closing balance.
--}}
@php
    use App\Pdf\Documents;
    use App\Support\Money;

    $s = $statement;
    $from = Documents::dates($s->from);
    $to = Documents::dates($s->to);
    $issued = Documents::dates(now('Asia/Beirut'));
    $closing = $s->closingCents();
    $withProperty = $s->showsProperty();

    $places = $s->properties->map(fn ($p) => Documents::both(fn () => $p->fullLabel()));
    $signed = fn (int $cents): string => Money::format($cents);
@endphp

@extends('pdf.layout', ['title' => Documents::t('Account statement')])

@section('content')
<style>
    .info td { padding: 0 0 3.5mm; }
    .info .value { font-family: jakartasb; font-size: 10.5pt; }
    .info .value-ar { font-family: plexarabic; font-weight: bold; font-size: 10.5pt; }

    .totals td { padding: 3.5mm 4mm; background-color: #F5F5F2; border: 0.8mm solid #FFFFFF; }
    /* No direction here: an rtl block would turn the whole cell (and its amount) right to left. */
    .totals .label-ar-plain { font-family: plexarabic; font-size: 9.5pt; color: #5C5C5C; }
    .totals td.closing .label-ar-plain { color: #B8B8B8; }
    .totals td.closing { background-color: #111111; color: #FFFFFF; }
    .totals td.closing .label-en, .totals td.closing .label-ar { color: #B8B8B8; }
    .totals td.closing .fig { color: #C39A35; }

    .lines { margin-top: 6mm; }
    .lines th { background-color: #FAFAF8; border-bottom: 0.3mm solid #E7E6E1; padding: 2.2mm 2mm; font-weight: normal; text-align: left; vertical-align: bottom; }
    .lines th .en { font-family: jakartasb; font-size: 8pt; color: #5C5C5C; }
    .lines th .ar { font-family: plexarabic; font-weight: bold; font-size: 8.5pt; color: #5C5C5C; text-align: left; }
    .lines td { border-bottom: 0.3mm solid #EEEDE9; padding: 2.2mm 2mm; font-size: 9pt; }
    .lines .end { text-align: right; white-space: nowrap; }
    .lines th.end, .lines th.end .ar { text-align: right; }
    .lines .desc-ar { font-family: plexarabic; font-size: 9pt; color: #5C5C5C; direction: rtl; }
    .lines .receipt { font-size: 8pt; color: #6B5416; }
    .lines tr.edge td { background-color: #F7EFDB; font-family: jakartasb; }
    .lines tr.edge td .ar { font-family: plexarabic; font-weight: bold; }
    .ok { color: #067647; }

    .note { margin-top: 5mm; font-size: 8.5pt; color: #5C5C5C; }
</style>

<table class="info" width="100%">
    <tr>
        <td width="50%">
            <div class="label-en">{{ __('Client', [], 'en') }}</div>
            <div class="value">{{ Documents::text($s->client?->name) ?: '—' }}</div>
        </td>
        <td width="50%" class="ar" dir="rtl">
            <div class="label-ar">{{ __('Client', [], 'ar') }}</div>
            <div class="value-ar" dir="auto">{{ $s->client?->name ?? '—' }}</div>
        </td>
    </tr>
    <tr>
        <td>
            <div class="label-en">{{ __($s->property ? 'Property' : 'Properties', [], 'en') }}</div>
            <div class="value">
                @forelse ($places as $place)
                    <div>{{ Documents::text($place[0]) }}</div>
                @empty
                    —
                @endforelse
            </div>
        </td>
        <td class="ar" dir="rtl">
            <div class="label-ar">{{ __($s->property ? 'Property' : 'Properties', [], 'ar') }}</div>
            <div class="value-ar">
                @forelse ($places as $place)
                    <div dir="auto">{{ $place[1] }}</div>
                @empty
                    —
                @endforelse
            </div>
        </td>
    </tr>
    <tr>
        <td>
            <div class="label-en">{{ __('Period', [], 'en') }}</div>
            <div class="value">{{ $from[0] }} – {{ $to[0] }}</div>
        </td>
        <td class="ar" dir="rtl">
            <div class="label-ar">{{ __('Period', [], 'ar') }}</div>
            <div class="value-ar">{{ __('From :from to :to', ['from' => $from[1], 'to' => $to[1]], 'ar') }}</div>
        </td>
    </tr>
    <tr>
        <td>
            <div class="label-en">{{ __('Issued on', [], 'en') }}</div>
            <div class="value">{{ $issued[0] }}</div>
        </td>
        <td class="ar" dir="rtl">
            <div class="label-ar">{{ __('Issued on', [], 'ar') }}</div>
            <div class="value-ar">{{ $issued[1] }}</div>
        </td>
    </tr>
</table>

@php($totals = [['Opening balance', $s->openingCents], ['Charges (statement)', $s->chargesCents()], ['Payments', $s->paymentsCents()], ['Closing balance', $closing]])
{{-- Figures in their own cells: mPDF sets a cell holding Arabic right to left, which would flip "-$200.00". --}}
<table class="totals" width="100%">
    <tr>
        @foreach ($totals as $i => [$label])
            <td width="25%" @class(['closing' => $i === 3]) style="border-bottom: 0; padding-bottom: 0;">
                <div class="label-en">{{ __($label, [], 'en') }}</div>
                <div class="label-ar-plain" style="color: {{ $i === 3 ? '#B8B8B8' : '#5C5C5C' }};">{{ __($label, [], 'ar') }}</div>
            </td>
        @endforeach
    </tr>
    <tr>
        @foreach ($totals as $i => [, $cents])
            <td @class(['closing' => $i === 3]) style="border-top: 0; padding-top: 1mm; font-family: jakartaxb; font-size: 14pt; letter-spacing: -0.3pt; color: {{ $i === 3 ? '#C39A35' : '#111111' }};">{{ $signed($cents) }}</td>
        @endforeach
    </tr>
</table>

<table class="lines" width="100%" repeat_header="1">
    <thead>
        <tr>
            <th width="13%"><div class="en">{{ __('Date', [], 'en') }}</div><div class="ar">{{ __('Date', [], 'ar') }}</div></th>
            <th width="{{ $withProperty ? 26 : 45 }}%"><div class="en">{{ __('Description', [], 'en') }}</div><div class="ar">{{ __('Description', [], 'ar') }}</div></th>
            @if ($withProperty)
                <th width="19%"><div class="en">{{ __('Property', [], 'en') }}</div><div class="ar">{{ __('Property', [], 'ar') }}</div></th>
            @endif
            <th width="14%" class="end"><div class="en">{{ __('Charge (statement)', [], 'en') }}</div><div class="ar">{{ __('Charge (statement)', [], 'ar') }}</div></th>
            <th width="14%" class="end"><div class="en">{{ __('Payment', [], 'en') }}</div><div class="ar">{{ __('Payment', [], 'ar') }}</div></th>
            <th width="14%" class="end"><div class="en">{{ __('Balance', [], 'en') }}</div><div class="ar">{{ __('Balance', [], 'ar') }}</div></th>
        </tr>
    </thead>
    <tbody>
        <tr class="edge">
            <td class="num">{{ $s->from->format('d/m/Y') }}</td>
            <td colspan="{{ $withProperty ? 4 : 3 }}">{{ __('Opening balance', [], 'en') }} &nbsp;·&nbsp; <span class="ar">{{ __('Opening balance', [], 'ar') }}</span></td>
            <td class="end num">{{ $signed($s->openingCents) }}</td>
        </tr>
        @forelse ($s->rows as $row)
            <tr>
                <td class="num">{{ $row['date']->format('d/m/Y') }}</td>
                <td>
                    <div>{{ Documents::text($row['title']) }}</div>
                    @if ($row['title_ar'] !== $row['title'])
                        <div class="desc-ar">{{ Documents::text($row['title_ar']) }}</div>
                    @endif
                    @if ($row['receipt'])
                        <div class="receipt">{{ __('Receipt :number', ['number' => $row['receipt']], 'en') }} · {{ Documents::rtl(__('Receipt voucher', [], 'ar')) }}</div>
                    @endif
                </td>
                @if ($withProperty)
                    <td>{{ Documents::text($row['property']->fullLabel()) }}</td>
                @endif
                <td class="end num">{{ $row['charge'] > 0 ? Money::format($row['charge']) : '' }}</td>
                <td class="end num ok">{{ $row['payment'] > 0 ? Money::format($row['payment']) : '' }}</td>
                <td class="end num">{{ $signed($row['balance']) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ $withProperty ? 6 : 5 }}" class="muted" style="text-align: center; padding: 5mm 2mm;">
                    {{ __('No charges or payments in this period.', [], 'en') }} &nbsp;·&nbsp; <span class="ar">{{ __('No charges or payments in this period.', [], 'ar') }}</span>
                </td>
            </tr>
        @endforelse
        <tr class="edge">
            <td class="num">{{ $s->to->format('d/m/Y') }}</td>
            <td colspan="{{ $withProperty ? 2 : 1 }}">{{ __('Closing balance', [], 'en') }} &nbsp;·&nbsp; <span class="ar">{{ __('Closing balance', [], 'ar') }}</span></td>
            <td class="end num">{{ Money::format($s->chargesCents()) }}</td>
            <td class="end num ok">{{ Money::format($s->paymentsCents()) }}</td>
            <td class="end num">{{ $signed($closing) }}</td>
        </tr>
    </tbody>
</table>

<table class="note" width="100%">
    <tr>
        <td width="50%">{{ __('A positive balance is due; a negative balance is a credit.', [], 'en') }}</td>
        <td width="50%" class="ar" dir="rtl">{{ __('A positive balance is due; a negative balance is a credit.', [], 'ar') }}</td>
    </tr>
</table>
@endsection
