{{--
    Receipt voucher (سند قبض) for one cash payment, in the app's current language: number, date, amount
    in figures and in words, received from, for (description, property and period), department.
    Who collected it is never printed (it is kept in the app).
    Either $payment (a client's payment on a property) or $rentPayment (a tenant's rent): both come from the
    same voucher book.
--}}
@php
    use App\Pdf\Documents;
    use App\Support\AmountInWords;
    use App\Support\Locales;
    use App\Support\Money;

    $rtl = Locales::isRtl();

    if (isset($rentPayment)) {
        // Rent: received from the tenant, for the installment's period, in the rental department.
        $voucher = $rentPayment;
        $property = $rentPayment->lease->property;
        $for = __('Rent');
        $period = [$rentPayment->installment->period_from, $rentPayment->installment->period_to];
        $department = __('Rental management');
    } else {
        $voucher = $payment;
        $property = $payment->property;
        $for = $payment->description ?? __('Payment on account');
        $period = $payment->period_from && $payment->period_to ? [$payment->period_from, $payment->period_to] : null;
        $department = __('Third-party property management');
    }

    // One line of the form: label and value.
    $rows = [
        [__('Received from'), $voucher->received_from ?? '—'],
        [__('For'), $for],
        [__('Property'), $property->fullLabel()],
    ];
    if ($period) {
        [$from, $to] = [Documents::date($period[0]), Documents::date($period[1])];
        $rows[] = [__('Period'), $rtl ? __('From :from to :to', ['from' => $from, 'to' => $to]) : $from.' – '.$to];
    }
    $rows[] = [__('Department'), $department];
    $rows[] = [__('Payment method'), __('Cash')];
@endphp

@extends('pdf.layout', [
    'title' => __('Receipt voucher'),
    'number' => e(__('No.')).' <b class="num" style="color: #111111;">'.e($voucher->receiptNumber()).'</b>',
])

@section('content')
<style>
    .meta td { padding: 0 0 4mm; }
    .meta .value { font-size: 11pt; }

    .amount { background-color: #F7EFDB; border-radius: 4mm; padding: 5mm 6mm; margin-bottom: 7mm; }
    .amount .figure { font-family: jakartaxb; font-size: 26pt; letter-spacing: -0.6pt; color: #111111; }
    .amount .currency { font-family: jakartasb; font-size: 10pt; color: #6B5416; }
    .amount .words { font-size: {{ $rtl ? '12pt' : '10.5pt' }}; color: #111111; padding-top: 2mm; line-height: 1.6; }

    .form td { border-bottom: 0.3mm solid #EEEDE9; padding: 3.2mm 0; vertical-align: middle; }
    .form .value { font-size: 11pt; padding: 3.2mm 4mm; }

    .thanks { margin-top: 9mm; text-align: center; color: #5C5C5C; font-size: 9.5pt; }
</style>

<table class="meta" width="100%">
    <tr>
        <td>
            <div class="label">{{ __('Date') }}</div>
            <div class="value strong">{{ Documents::date($voucher->payment_date) }}</div>
        </td>
    </tr>
</table>

<div class="amount">
    <table width="100%">
        <tr>
            <td><div class="label">{{ __('The sum of') }}</div></td>
        </tr>
        <tr>
            <td style="text-align: center; padding-top: 1mm;">
                <span class="figure num">{{ Documents::ltr(Money::format($voucher->amount_cents)) }}</span> <span class="currency">USD</span>
            </td>
        </tr>
        <tr>
            <td class="words">{{ $rtl ? AmountInWords::arabic($voucher->amount_cents) : AmountInWords::english($voucher->amount_cents) }}</td>
        </tr>
    </table>
</div>

<table class="form" width="100%">
    @foreach ($rows as [$label, $value])
        <tr>
            <td width="26%"><span class="label">{{ $label }}</span></td>
            <td width="74%" class="value strong">{{ Documents::text($value) }}</td>
        </tr>
    @endforeach
</table>

<div class="thanks">{{ __('Thank you.') }}</div>
@endsection
