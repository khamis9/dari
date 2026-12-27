{{--
    "For sale", with the asking price when one is set. Admin screens only: clients, tenants and building
    contacts never see that a property is for sale.
--}}
@props(['property', 'price' => false])

@if ($property->for_sale)
    <span {{ $attributes->class('inline-flex shrink-0 items-center gap-[5px] rounded-full bg-gold-tint px-[9px] py-1 text-[12px] font-semibold whitespace-nowrap text-gold-text') }} data-test="sale-chip">
        {{ __('For sale') }}
        @if ($price && $property->asking_price_cents !== null)
            <span aria-hidden="true">·</span>
            <bdi dir="ltr" class="font-latin">{{ \App\Support\Money::compact($property->asking_price_cents) }}</bdi>
        @endif
    </span>
@endif
