{{--
    Balance status pill: red with a clock when money is owed, green with a check otherwise. Never colour alone.
    Sizes from the mockups: sm (building cards), md (apartment balance card), lg (client's black property card).
--}}
@props(['owes' => false, 'size' => 'sm'])

<span {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-[5px] rounded-full whitespace-nowrap',
    'px-[9px] py-1 text-[12px] font-semibold' => $size === 'sm',
    'px-2.5 py-1.5 text-[12.5px] font-bold' => $size === 'md',
    'px-2.5 py-[5px] text-[13px] font-bold' => $size === 'lg',
    'bg-owes-tint text-owes' => $owes,
    'bg-ok-tint text-ok' => ! $owes,
]) }}>
    <x-icon :name="$owes ? 'clock' : 'check'" :size="$size === 'sm' ? 12 : 13" :stroke="$owes ? 2.4 : 2.6" />
    {{ $slot }}
</span>
