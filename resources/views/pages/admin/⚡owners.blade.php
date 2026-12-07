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
    <x-section-heading icon="users" :title="__('Owners')" :level="1" />

    @if ($this->owners->isEmpty())
        <x-empty-state icon="users">{{ __('No owners yet. Add one from an apartment.') }}</x-empty-state>
    @else
        <ul class="list-card">
            @foreach ($this->owners as $owner)
                <li wire:key="owner-{{ $owner->id }}">
                    <a href="{{ route('admin.owners.edit', $owner) }}" wire:navigate
                       class="pressable-row flex min-h-16 items-center gap-3 px-4 py-3">
                        <flux:avatar :name="$owner->name" :initials="$owner->initials()" size="sm" circle class="shrink-0 bg-brand-100! text-brand-800! dark:bg-brand-900! dark:text-brand-100!" />
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="font-semibold wrap-anywhere"><bdi>{{ $owner->name }}</bdi></div>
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
