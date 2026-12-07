<?php

use App\Enums\Role;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Owners')] class extends Component {
    #[Computed]
    public function owners()
    {
        return User::where('role', Role::Owner)
            ->with(['apartments' => fn ($q) => $q->with('building:id,name')->orderBy('number')])
            ->orderBy('name')
            ->get();
    }
}; ?>

<section class="mx-auto w-full max-w-3xl space-y-4">
    <flux:heading size="xl" level="1">{{ __('Owners') }}</flux:heading>

    @if ($this->owners->isEmpty())
        <flux:text class="py-8 text-center">{{ __('No owners yet. Add one from an apartment.') }}</flux:text>
    @else
        <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($this->owners as $owner)
                <li wire:key="owner-{{ $owner->id }}">
                    <a href="{{ route('admin.owners.edit', $owner) }}" wire:navigate
                       class="flex min-h-14 items-center gap-3 px-4 py-3 active:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent dark:active:bg-zinc-800">
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="font-medium wrap-anywhere"><bdi>{{ $owner->name }}</bdi></div>
                            <flux:text size="sm"><span dir="ltr">{{ $owner->phone }}</span></flux:text>
                            @if ($owner->apartments->isEmpty())
                                <flux:text size="sm">{{ __('No apartments') }}</flux:text>
                            @else
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($owner->apartments as $apt)
                                        <flux:badge size="sm"><bdi>{{ $apt->building->name }}</bdi>&nbsp;·&nbsp;<bdi>{{ $apt->number }}</bdi></flux:badge>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        <flux:icon.chevron-right variant="mini" class="shrink-0 text-zinc-400 rtl:-scale-x-100" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
