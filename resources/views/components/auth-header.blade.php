@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-1.5 text-center leading-[normal]">
    <h1 class="text-[22px] font-extrabold ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]">{{ $title }}</h1>
    <p class="text-[14px] text-muted">{{ $description }}</p>
</div>
