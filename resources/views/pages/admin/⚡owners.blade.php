<?php

use App\Enums\Role;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Owners')] class extends Component {
    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    #[Computed]
    public function owners()
    {
        return User::where('role', Role::Owner)
            ->with(['apartments' => fn ($q) => $q->with('building:id,name')->orderBy('number')])
            ->orderBy('name')
            ->get();
    }
}; ?>

<div class="flex flex-col gap-5 leading-[normal]">
    <x-page-header :title="__('Owners')" />

    @if ($this->owners->isEmpty())
        <x-empty-state icon="users">{{ __('No owners yet. Add one from an apartment.') }}</x-empty-state>
    @else
        <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
            @foreach ($this->owners as $owner)
                <li wire:key="owner-{{ $owner->id }}">
                    <a href="{{ route('admin.owners.edit', $owner) }}" wire:navigate class="pressable flex items-center gap-3 py-3">
                        <span class="flex size-[46px] shrink-0 items-center justify-center rounded-full bg-border text-[16px] font-bold" aria-hidden="true">{{ $owner->initial() }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <p class="min-w-0 truncate text-[15px] font-semibold"><bdi>{{ $owner->name }}</bdi></p>
                                <x-account-status :user="$owner" />
                            </div>
                            <p class="mt-0.5 text-[13px] text-muted"><bdi dir="ltr">{{ \App\Models\User::displayPhone($owner->phone) }}</bdi></p>
                            @if ($owner->apartments->isEmpty())
                                <p class="mt-1 text-[12.5px] text-muted">{{ __('No apartments') }}</p>
                            @else
                                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($owner->apartments as $apt)
                                        <li class="max-w-full truncate rounded-full bg-segment px-2.5 py-1 text-[12px] font-semibold text-fg-2"><bdi>{{ $apt->building->name }}</bdi> · <bdi class="font-latin">{{ $apt->number }}</bdi></li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                        <x-icon name="forward" :size="18" class="text-muted" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
