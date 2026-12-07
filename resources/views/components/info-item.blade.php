@props(['label', 'wide' => false])

<div @class(['min-w-0 space-y-1', 'sm:col-span-2' => $wide])>
    <dt class="text-xs font-medium text-muted-foreground">{{ $label }}</dt>
    <dd {{ $attributes->class('text-sm text-foreground wrap-anywhere') }}>{{ $slot }}</dd>
</div>
