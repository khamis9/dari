@php($target = \App\Support\Locales::other())

<form method="POST" action="{{ route('locale.update') }}" {{ $attributes }}>
    @csrf
    <input type="hidden" name="locale" value="{{ $target }}">
    <flux:button type="submit" variant="ghost" data-test="language-switch">
        {{ \App\Support\Locales::label($target) }}
    </flux:button>
</form>
