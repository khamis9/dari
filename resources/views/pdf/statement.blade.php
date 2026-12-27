{{--
    Statement of account for one property or for all of a client's properties, in the app's current language:
    the period, the opening balance, every charge and payment with the running balance, the closing balance.
--}}
@php
    use App\Pdf\Documents;
    use App\Support\Locales;
    use App\Support\Money;

    $s = $statement;
    $rtl = Locales::isRtl();
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $from = Documents::date($s->from);
    $to = Documents::date($s->to);
    $closing = $s->closingCents();
    $withProperty = $s->showsProperty();
    // Amounts stay left to right ("-$200.00") in either language.
    $money = fn (int $cents): string => Documents::ltr(Money::format($cents));
@endphp

@extends('pdf.layout', ['title' => __('Statement of account')])

@section('content')
<style>
    .info td { padding: 0 0 3.5mm; }
    .info .value { font-size: 10.5pt; }

    .totals td { padding: 3.5mm 4mm; background-color: #F5F5F2; border: 0.8mm solid #FFFFFF; }
    .totals td.closing { background-color: #111111; color: #FFFFFF; }

    .lines { margin-top: 6mm; }
    .lines th { background-color: #FAFAF8; border-bottom: 0.3mm solid #E7E6E1; padding: 2.2mm 2mm; vertical-align: bottom; font-size: 8pt; color: #5C5C5C; text-align: {{ $start }}; font-weight: bold; }
    .lines td { border-bottom: 0.3mm solid #EEEDE9; padding: 2.2mm 2mm; font-size: 9pt; }
    .lines .end { text-align: {{ $end }}; white-space: nowrap; }
    .lines th.end { text-align: {{ $end }}; }
    .lines .receipt { font-size: 8pt; color: #6B5416; }
    .lines tr.edge td { background-color: #F7EFDB; font-weight: bold; }
    .ok { color: #067647; }

    .note { margin-top: 5mm; font-size: 8.5pt; color: #5C5C5C; }
</style>

<table class="info" width="100%">
    <tr>
        <td width="50%">
            <div class="label">{{ __('Client') }}</div>
            <div class="value strong">{{ Documents::text($s->client?->name) ?: '—' }}</div>
        </td>
        <td width="50%">
            <div class="label">{{ $s->property ? __('Property') : __('Properties') }}</div>
            <div class="value strong">
                @forelse ($s->properties as $property)
                    <div>{{ Documents::text($property->fullLabel()) }}</div>
                @empty
                    —
                @endforelse
            </div>
        </td>
    </tr>
    <tr>
        <td>
            <div class="label">{{ __('Period') }}</div>
            <div class="value strong">{{ $rtl ? __('From :from to :to', ['from' => $from, 'to' => $to]) : $from.' – '.$to }}</div>
        </td>
        <td>
            <div class="label">{{ __('Issued on') }}</div>
            <div class="value strong">{{ Documents::date(now('Asia/Beirut')) }}</div>
        </td>
    </tr>
</table>

{{-- Over several properties the closing balance is a net one: a credit on one lowers what another owes. --}}
@php($closingLabel = $withProperty ? __('Net balance') : __('Closing balance'))
@php($totals = [[__('Opening balance'), $s->openingCents], [__('Charges (statement)'), $s->chargesCents()], [__('Payments'), $s->paymentsCents()], [$closingLabel, $closing]])
<table class="totals" width="100%">
    <tr>
        @foreach ($totals as $i => [$label])
            <td width="25%" @class(['closing' => $i === 3]) style="border-bottom: 0; padding-bottom: 0;">
                <div class="label" style="color: {{ $i === 3 ? '#B8B8B8' : '#5C5C5C' }};">{{ $label }}</div>
            </td>
        @endforeach
    </tr>
    <tr>
        @foreach ($totals as $i => [, $cents])
            <td @class(['closing' => $i === 3]) style="border-top: 0; padding-top: 1mm; font-family: jakartaxb; font-size: 14pt; letter-spacing: -0.3pt; color: {{ $i === 3 ? '#C39A35' : '#111111' }};">{{ $money($cents) }}</td>
        @endforeach
    </tr>
</table>

<table class="lines" width="100%" repeat_header="1">
    <thead>
        <tr>
            <th width="13%">{{ __('Date') }}</th>
            <th width="{{ $withProperty ? 26 : 45 }}%">{{ __('Description') }}</th>
            @if ($withProperty)
                <th width="19%">{{ __('Property') }}</th>
            @endif
            <th width="14%" class="end">{{ __('Charge (statement)') }}</th>
            <th width="14%" class="end">{{ __('Payment') }}</th>
            <th width="14%" class="end">{{ __('Balance') }}</th>
        </tr>
    </thead>
    <tbody>
        <tr class="edge">
            <td class="num">{{ $s->from->format('d/m/Y') }}</td>
            <td colspan="{{ $withProperty ? 4 : 3 }}">{{ __('Opening balance') }}</td>
            <td class="end num">{{ $money($s->openingCents) }}</td>
        </tr>
        @forelse ($s->rows as $row)
            <tr>
                <td class="num">{{ $row['date']->format('d/m/Y') }}</td>
                <td>
                    <div>{{ Documents::text($rtl ? $row['title_ar'] : $row['title']) }}</div>
                    @if ($row['receipt'])
                        <div class="receipt">{{ __('Receipt :number', ['number' => $row['receipt']]) }}</div>
                    @endif
                </td>
                @if ($withProperty)
                    <td>{{ Documents::text($row['property']->fullLabel()) }}</td>
                @endif
                <td class="end num">{{ $row['charge'] > 0 ? $money($row['charge']) : '' }}</td>
                <td class="end num ok">{{ $row['payment'] > 0 ? $money($row['payment']) : '' }}</td>
                <td class="end num">{{ $money($row['balance']) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ $withProperty ? 6 : 5 }}" class="muted" style="text-align: center; padding: 5mm 2mm;">
                    {{ __('No charges or payments in this period.') }}
                </td>
            </tr>
        @endforelse
        <tr class="edge">
            <td class="num">{{ $s->to->format('d/m/Y') }}</td>
            <td colspan="{{ $withProperty ? 2 : 1 }}">{{ $closingLabel }}</td>
            <td class="end num">{{ $money($s->chargesCents()) }}</td>
            <td class="end num ok">{{ $money($s->paymentsCents()) }}</td>
            <td class="end num">{{ $money($closing) }}</td>
        </tr>
    </tbody>
</table>

<div class="note">{{ __('A positive balance is due; a negative balance is a credit.') }}</div>
@endsection
