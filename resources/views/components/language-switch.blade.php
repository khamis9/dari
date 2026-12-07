{{-- Switches to the other language: "ع" on English pages, "EN" on Arabic pages. --}}
@php($target = \App\Support\Locales::other())

<form method="POST" action="{{ route('locale.update') }}" {{ $attributes }}>
    @csrf
    <input type="hidden" name="locale" value="{{ $target }}">
    <button type="submit" lang="{{ $target }}" aria-label="{{ \App\Support\Locales::label($target) }}" data-test="language-switch"
        @class([
            'flex size-11 items-center justify-center rounded-xl text-fg-2 transition-colors hover:bg-fg/5',
            'font-arabic text-[17px] font-semibold' => $target === 'ar',
            'font-latin text-sm font-bold' => $target !== 'ar',
        ])>
        {{ \App\Support\Locales::short($target) }}
    </button>
</form>
