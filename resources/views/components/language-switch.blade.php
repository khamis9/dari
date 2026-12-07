@php($target = \App\Support\Locales::other())

<form method="POST" action="{{ route('locale.update') }}" {{ $attributes }}>
    @csrf
    <input type="hidden" name="locale" value="{{ $target }}">
    <flux:button type="submit" variant="ghost" icon="language" class="gap-2 px-2.5 text-muted-foreground! hover:text-foreground!" data-test="language-switch">
        <span lang="{{ $target }}" class="text-foreground">{{ \App\Support\Locales::label($target) }}</span>
    </flux:button>
</form>
