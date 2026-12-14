{{--
    A labelled figure inside a card (a <div> of a <dl>): a money amount ($cents) or a count or short text ($value).
    $owes: money that is due, in red with a clock (only while it is above zero). $note: a muted line under it.
--}}
@props(['label', 'cents' => null, 'value' => null, 'owes' => false, 'note' => null])

@php($late = $owes && ($cents ?? $value) > 0)

<div {{ $attributes->class('min-w-0') }}>
    <dt class="text-[12.5px] text-muted">{{ $label }}</dt>
    <dd @class(['mt-0.5 flex items-center gap-1.5 text-[17px] font-bold wrap-anywhere', 'text-owes' => $late])>
        @if ($late)
            <x-icon name="clock" :size="14" :stroke="2.4" />
        @endif
        @if ($cents !== null)
            <bdi dir="ltr" class="font-latin">{{ \App\Support\Money::format($cents) }}</bdi>
        @else
            <span>{{ $value }}</span>
        @endif
    </dd>
    @if ($note)
        <dd class="text-[12.5px] text-muted">{{ $note }}</dd>
    @endif
</div>
