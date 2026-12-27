{{--
    Line icons drawn as in the approved mockups (docs/design/screens): 24px grid, round caps,
    stroke in currentColor. Directional icons (back, forward, logout) flip in RTL.
--}}
@props(['name', 'size' => 20, 'stroke' => 2])

<svg {{ $attributes->class(['shrink-0', 'rtl:-scale-x-100' => in_array($name, ['back', 'forward', 'logout', 'sidebar'], true)]) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $stroke }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('back')
            <path d="M15 18l-6-6 6-6"/>
            @break
        @case('forward')
            <path d="M9 18l6-6-6-6"/>
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('receipt')
            <path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>
            @break
        @case('cash')
            <rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>
            @break
        @case('whatsapp')
            <path d="M3.5 20.5l1.3-4A8.5 8.5 0 1 1 8 19.6z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1.2-1.4-2-1-1 .8a4 4 0 0 1-2.1-2.1l.8-1-1-2z"/>
            @break
        @case('clock')
            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
            @break
        @case('check')
            <path d="M5 12.5l4.5 4.5L19 7.5"/>
            @break
        @case('arrow-down')
            <path d="M12 4v14M6 12l6 6 6-6"/>
            @break
        @case('pin')
            <path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>
            @break
        @case('buildings')
            <path d="M4 21V7l8-4 8 4v14"/><path d="M9 21v-5h6v5"/>
            @break
        @case('home')
            <path d="M3.5 11L12 3.5 20.5 11"/><path d="M5.5 9.5V20.5h13V9.5"/><path d="M10 20.5v-6h4v6"/>
            @break
        @case('users')
            <circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5M16 4.5a3.5 3.5 0 0 1 0 7M18 14.8c2 .6 3.2 2.4 3.5 5.2"/>
            @break
        @case('settings')
            <circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>
            @break
        @case('sun')
            <circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>
            @break
        @case('moon')
            <path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>
            @break
        @case('auto')
            <circle cx="12" cy="12" r="8.5"/><path d="M12 3.5a8.5 8.5 0 0 1 0 17z" fill="currentColor" stroke="none"/>
            @break
        @case('megaphone')
            <path d="M4 10v4h3l6 4V6L7 10z"/><path d="M17 9.5a3.5 3.5 0 0 1 0 5"/>
            @break
        @case('bell')
            <path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 1.5h-15z"/><path d="M10 20.5a2.2 2.2 0 0 0 4 0"/>
            @break
        @case('share')
            <path d="M12 14.5V3M8 7l4-4 4 4"/><path d="M8.5 10.5H6v10h12v-10h-2.5"/>
            @break
        @case('trash')
            <path d="M4 7h16M10 11v6M14 11v6M5.5 7l1 13h11l1-13M9 7V4h6v3"/>
            @break
        @case('alert')
            <path d="M12 3.5L2.5 20h19z"/><path d="M12 10v4.5M12 17.5v.01"/>
            @break
        @case('photo')
            <rect x="3" y="4.5" width="18" height="15" rx="2.5"/><circle cx="8.5" cy="9.5" r="1.6"/><path d="M21 15.5l-4.5-4.5L7 19.5"/>
            @break
        @case('note')
            <path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h4"/>
            @break
        @case('print')
            <path d="M7 9V3h10v6M7 17H4.5A1.5 1.5 0 0 1 3 15.5v-5A1.5 1.5 0 0 1 4.5 9h15a1.5 1.5 0 0 1 1.5 1.5v5a1.5 1.5 0 0 1-1.5 1.5H17"/><path d="M7 14h10v7H7z"/>
            @break
        @case('download')
            <path d="M12 4v11M7 10.5l5 5 5-5"/><path d="M5 20h14"/>
            @break
        @case('close')
            <path d="M6 6l12 12M18 6L6 18"/>
            @break
        @case('key')
            <circle cx="7.5" cy="15.5" r="4"/><path d="M10.5 12.5L20 3M16.5 6.5l3 3M14 9l2 2"/>
            @break
        @case('wrench')
            <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.8-3.8a6 6 0 0 1-8 8l-6.9 6.9a2.1 2.1 0 0 1-3-3l6.9-6.9a6 6 0 0 1 8-8z"/>
            @break
        @case('briefcase')
            <rect x="3" y="7.5" width="18" height="12.5" rx="2.5"/><path d="M8.5 7.5V5.5A1.5 1.5 0 0 1 10 4h4a1.5 1.5 0 0 1 1.5 1.5v2M3 12.5h18M12 11.5v2"/>
            @break
        @case('brush')
            <rect x="4" y="3.5" width="13" height="6" rx="1.5"/><path d="M17 6.5h3V12h-8v3"/><path d="M10.5 15h3v6h-3z"/>
            @break
        @case('sparkle')
            <path d="M11 4l1.9 5.1L18 11l-5.1 1.9L11 18l-1.9-5.1L4 11l5.1-1.9z"/><path d="M18.5 15.5v5M16 18h5"/>
            @break
        @case('scale')
            <path d="M12 4v16M8 20h8M5 7h14"/><path d="M5 7l-2.5 6.5a2.6 2.6 0 0 0 5 0zM19 7l-2.5 6.5a2.6 2.6 0 0 0 5 0z"/>
            @break
        @case('chart')
            <path d="M4 20h16M7 20v-7M12 20V5M17 20v-10"/>
            @break
        @case('calendar')
            <rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>
            @break
        @case('wallet')
            <path d="M18 8V5.5A1.5 1.5 0 0 0 16.5 4H6a2.5 2.5 0 0 0-2.5 2.5v11A2.5 2.5 0 0 0 6 20h13a1.5 1.5 0 0 0 1.5-1.5v-9A1.5 1.5 0 0 0 19 8H5.5"/><path d="M16 14v.01"/>
            @break
        @case('bolt')
            <path d="M13 3L5 13.5h6L10 21l9-11h-6.5z"/>
            @break
        @case('drop')
            <path d="M12 3.5s6.5 6.6 6.5 11a6.5 6.5 0 0 1-13 0c0-4.4 6.5-11 6.5-11z"/>
            @break
        @case('ban')
            <circle cx="12" cy="12" r="9"/><path d="M5.7 5.7l12.6 12.6"/>
            @break
        @case('logout')
            <path d="M14 4H6.5A1.5 1.5 0 0 0 5 5.5v13A1.5 1.5 0 0 0 6.5 20H14"/><path d="M16 8l4 4-4 4M20 12H10"/>
            @break
        @case('search')
            <circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>
            @break
        @case('sort-up')
            <path d="M8 14l4-4 4 4"/>
            @break
        @case('sort-down')
            <path d="M8 10l4 4 4-4"/>
            @break
        @case('sort')
            <path d="M8 9l4-4 4 4M8 15l4 4 4-4"/>
            @break
        @case('eye')
            <path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>
            @break
        @case('eye-off')
            <path d="M9.9 5.8A9 9 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a16 16 0 0 1-2.6 3.3M6.2 7.6A15.6 15.6 0 0 0 2.5 12S6 18.5 12 18.5a9 9 0 0 0 4-.9M10 10a2.8 2.8 0 0 0 4 4M4 4l16 16"/>
            @break
        @case('grip')
            <path d="M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01"/>
            @break
        @case('sidebar')
            <rect x="3" y="4" width="18" height="16" rx="2.5"/><path d="M9 4v16"/>
            @break
    @endswitch
</svg>
