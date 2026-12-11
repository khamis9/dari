{{--
    Receipt voucher (سند قبض) for one cash payment, English and Arabic side by side: number, date, amount
    in figures and in words, received from, for (description, property and period), department.
    Who collected it is never printed (it is kept in the app).
    Either $payment (a client's payment on a property) or $rentPayment (a tenant's rent): both come from the
    same voucher book.
--}}
@php
    use App\Pdf\Documents;
    use App\Support\AmountInWords;
    use App\Support\Money;

    if (isset($rentPayment)) {
        // Rent: received from the tenant, for the installment's period, in the rental department.
        $voucher = $rentPayment;
        $property = $rentPayment->lease->property;
        $for = Documents::t('Rent');
        $period = [Documents::dates($rentPayment->installment->period_from), Documents::dates($rentPayment->installment->period_to)];
        $department = Documents::t('Rental management');
    } else {
        $voucher = $payment;
        $property = $payment->property;
        $for = $payment->description !== null ? [$payment->description, null] : Documents::t('Payment on account');
        $period = $payment->period_from && $payment->period_to
            ? [Documents::dates($payment->period_from), Documents::dates($payment->period_to)]
            : null;
        $department = Documents::t('Third-party property management');
    }

    $date = Documents::dates($voucher->payment_date);
    $place = Documents::both(fn () => $property->fullLabel());

    // One line of the form: English label, the value, Arabic label.
    $rows = [
        ['Received from', [$voucher->received_from ?? '—', null]],
        ['For', $for],
        ['Property', $place[0] === $place[1] ? [$place[0], null] : $place],
    ];
    if ($period) {
        $rows[] = ['Period', [$period[0][0].' – '.$period[1][0], $period[0][1].' – '.$period[1][1]]];
    }
    $rows[] = ['Department', $department];
    $rows[] = ['Payment method', Documents::t('Cash')];
@endphp

@extends('pdf.layout', [
    'title' => Documents::t('Receipt voucher'),
    'number' => e(__('No.', [], 'en')).' <b class="num">'.e($voucher->receiptNumber()).'</b> <span class="ar">'.e(__('No.', [], 'ar')).'</span>',
])

@section('content')
<style>
    .meta td { padding: 0 0 4mm; }
    .meta .value { font-family: jakartasb; font-size: 11pt; }
    .meta .value-ar { font-family: plexarabic; font-weight: bold; font-size: 11pt; }

    .amount { background-color: #F7EFDB; border-radius: 4mm; padding: 5mm 6mm; margin-bottom: 7mm; }
    .amount .figure { font-family: jakartaxb; font-size: 26pt; letter-spacing: -0.6pt; color: #111111; }
    .amount .currency { font-family: jakartasb; font-size: 10pt; color: #6B5416; }
    .amount .words { font-size: 10.5pt; color: #111111; padding-top: 2mm; }
    .amount .words-ar { font-family: plexarabic; font-size: 12pt; color: #111111; text-align: right; direction: rtl; padding-top: 1mm; line-height: 1.6; }

    .form td { border-bottom: 0.3mm solid #EEEDE9; padding: 3.2mm 0; vertical-align: middle; }
    .form .value { font-family: jakartasb; font-size: 11pt; padding: 3.2mm 4mm; text-align: center; }
    .form .value-ar { font-family: plexarabic; font-weight: bold; font-size: 11pt; direction: rtl; }

    .thanks { margin-top: 9mm; text-align: center; color: #5C5C5C; font-size: 9.5pt; }
</style>

<table class="meta" width="100%">
    <tr>
        <td width="50%">
            <div class="label-en">{{ __('Date', [], 'en') }}</div>
            <div class="value">{{ $date[0] }}</div>
        </td>
        <td width="50%" class="ar" dir="rtl">
            <div class="label-ar">{{ __('Date', [], 'ar') }}</div>
            <div class="value-ar">{{ $date[1] }}</div>
        </td>
    </tr>
</table>

<div class="amount">
    <table width="100%">
        <tr>
            <td width="50%" style="vertical-align: bottom;">
                <div class="label-en">{{ __('The sum of', [], 'en') }}</div>
            </td>
            <td width="50%" class="ar" dir="rtl" style="vertical-align: bottom;">
                <div class="label-ar">{{ __('The sum of', [], 'ar') }}</div>
            </td>
        </tr>
        <tr>
            <td colspan="2" style="text-align: center; padding-top: 1mm;">
                <span class="figure num">{{ Money::format($voucher->amount_cents) }}</span> <span class="currency">USD</span>
            </td>
        </tr>
        <tr>
            <td colspan="2" class="words">{{ AmountInWords::english($voucher->amount_cents) }}</td>
        </tr>
        <tr>
            <td colspan="2" class="words-ar" dir="rtl">{{ AmountInWords::arabic($voucher->amount_cents) }}</td>
        </tr>
    </table>
</div>

<table class="form" width="100%">
    @foreach ($rows as [$label, $value])
        <tr>
            <td width="24%"><span class="label-en">{{ __($label, [], 'en') }}</span></td>
            <td width="52%" class="value">
                <div>{{ Documents::text($value[0]) }}</div>
                @if ($value[1] !== null && $value[1] !== $value[0])
                    <div class="value-ar">{{ Documents::rtl($value[1]) }}</div>
                @endif
            </td>
            <td width="24%" class="ar" dir="rtl"><span class="label-ar">{{ __($label, [], 'ar') }}</span></td>
        </tr>
    @endforeach
</table>

<div class="thanks">
    {{ __('Thank you.', [], 'en') }} &nbsp;·&nbsp; <span class="ar" dir="rtl">{{ __('Thank you.', [], 'ar') }}</span>
</div>
@endsection
