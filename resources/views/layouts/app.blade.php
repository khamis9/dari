<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="mx-auto w-full max-w-5xl px-4! py-6! sm:px-6! lg:px-10! lg:py-10!">
        <div class="motion-safe:animate-enter">
            {{ $slot }}
        </div>
    </flux:main>
</x-layouts::app.sidebar>
