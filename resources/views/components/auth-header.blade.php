@props([
    'title',
    'description',
])

<div class="flex w-full flex-col gap-2 text-center">
    <h1 class="font-heading text-2xl leading-snug font-semibold text-foreground">{{ $title }}</h1>
    <p class="text-sm text-muted-foreground">{{ $description }}</p>
</div>
