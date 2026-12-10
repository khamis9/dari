<?php

use App\Enums\Role;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Admins')] class extends Component {
    #[Computed]
    public function admins()
    {
        // Active first, then by name.
        return User::where('role', Role::Admin)
            ->orderByRaw('CASE WHEN deactivated_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('name')
            ->get();
    }
}; ?>

<div>
    @include('partials.settings-heading')

    <x-pages::settings.layout current="admins" :heading="__('Admins')" :subheading="__('People who manage the buildings. Each one creates their own password from an invite.')">
        <x-slot:actions>
            <x-button size="sm" icon="plus" :href="route('admin.admins.create')" data-test="add-admin">{{ __('Add admin') }}</x-button>
        </x-slot:actions>

        <ul class="-my-1 divide-y divide-line">
            @foreach ($this->admins as $admin)
                <li wire:key="admin-{{ $admin->id }}">
                    <a href="{{ route('admin.admins.edit', $admin) }}" wire:navigate class="pressable flex items-center gap-3 py-3">
                        <span @class([
                            'flex size-[46px] shrink-0 items-center justify-center rounded-full text-[16px] font-bold',
                            'bg-border' => ! $admin->isDeactivated(),
                            'bg-segment text-muted' => $admin->isDeactivated(),
                        ]) aria-hidden="true">{{ $admin->initial() }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[15px] font-semibold">
                                <bdi>{{ $admin->name }}</bdi>
                                @if ($admin->is(auth()->user()))
                                    <span class="text-[13px] font-normal text-muted">({{ __('you') }})</span>
                                @endif
                            </p>
                            <p class="mt-0.5 text-[13px] text-muted"><bdi dir="ltr">{{ \App\Models\User::displayPhone($admin->phone) }}</bdi></p>
                            <x-account-status :user="$admin" class="mt-1.5" />
                        </div>
                        <x-icon name="forward" :size="18" class="text-muted" />
                    </a>
                </li>
            @endforeach
        </ul>
    </x-pages::settings.layout>
</div>
