{{--
    Settings sections: a segmented switch (Profile / Security / Appearance, + Options, Admins and Notifications for admins) and the open section in a card.
    $current names the open section (set by the page, so it stays right after Livewire updates).
--}}
@props(['current', 'heading' => null, 'subheading' => null, 'actions' => null])

@php
    $sections = [
        'profile' => [route('profile.edit'), __('Profile')],
        'security' => [route('security.edit'), __('Security')],
        'appearance' => [route('appearance.edit'), __('Appearance')],
    ];

    if (auth()->user()->isAdmin()) {
        $sections['options'] = [route('admin.options.index'), __('Options')];
        $sections['admins'] = [route('admin.admins.index'), __('Admins')];
        $sections['notifications'] = [route('admin.notification-settings.edit'), __('Notifications')];
    }
@endphp

<div class="flex flex-col gap-5 leading-[normal]">
    <nav aria-label="{{ __('Settings') }}" class="flex flex-wrap gap-0.5 rounded-[14px] bg-segment p-1">
        @foreach ($sections as $key => [$href, $label])
            <a href="{{ $href }}" wire:navigate @if ($key === $current) aria-current="page" @endif
               @class([
                   'flex h-10 min-w-0 flex-auto items-center justify-center rounded-[11px] px-2 text-[14px] transition-colors',
                   'max-lg:basis-[30%]' => count($sections) > 4,
                   'bg-ink font-bold text-gold' => $key === $current,
                   'font-semibold text-muted hover:text-fg' => $key !== $current,
               ])><span class="truncate">{{ $label }}</span></a>
        @endforeach
    </nav>

    <section class="rounded-[22px] bg-surface p-5 shadow-hairline" aria-labelledby="settings-section">
        <div class="flex items-start justify-between gap-3">
            <h2 id="settings-section" class="min-w-0 text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ $heading }}</h2>
            {{ $actions ?? '' }}
        </div>
        @if ($subheading)
            <p class="mt-1 text-[14px] leading-relaxed text-muted">{{ $subheading }}</p>
        @endif

        <div class="mt-5">{{ $slot }}</div>
    </section>
</div>
