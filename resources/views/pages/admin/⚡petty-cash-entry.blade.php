<?php

use App\Enums\PettyCashStatus;
use App\Models\PettyCashEntry;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| One petty cash spending with its receipt: an admin approves it, or rejects it with a reason. Its holder can change
| it until it is approved.
*/
new #[Title('Petty cash')] class extends Component {
    #[Locked]
    public PettyCashEntry $entry;

    /** What this admin is looking at: if the holder changes it meanwhile, it is not approved unseen. */
    #[Locked]
    public string $version = '';

    public bool $rejecting = false;
    public string $reason = '';

    public function mount(PettyCashEntry $entry): void
    {
        $this->authorize('view', $entry);
        abort_unless($entry->isSpending(), 404);

        $this->entry = $entry;
        $this->version = $entry->version();
    }

    #[Computed]
    public function receipts()
    {
        return $this->entry->attachments()->get();
    }

    public function approve(): void
    {
        $this->decide(null);
    }

    public function reject(): void
    {
        $this->reason = trim($this->reason);
        $this->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => __('Type why it is rejected.')], ['reason' => __('Reason')]);

        $this->decide($this->reason);
    }

    private function decide(?string $reason): void
    {
        $this->authorize('view', $this->entry);

        $decided = $this->entry->decide(Auth::user(), $this->version, $reason);

        // Changed or decided meanwhile: they see it as it is now.
        $this->version = $this->entry->version();
        $this->rejecting = false;
        unset($this->receipts);

        Flux::toast(variant: $decided ? 'success' : 'warning', text: match (true) {
            ! $decided => __('This spending changed meanwhile. Check it again.'),
            $reason === null => __('Spending approved.'),
            default => __('Spending rejected.'),
        });
    }
}; ?>

@php
    $entry->loadMissing('holder:id,name', 'decidedBy:id,name');
    $photos = $this->receipts->reject->isPdf()->values();
    $files = $this->receipts->filter->isPdf()->values();
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.petty-cash.index')" :label="__('Petty cash')"
               :crumbs="[[__('Services'), route('admin.services.index')], [__('Petty cash'), route('admin.petty-cash.index')], [$entry->holder->name, route('admin.petty-cash.holder', $entry->holder_id)], [__('Spending'), null]]">
        @can('update', $entry)
            <x-button variant="link" size="sm" :href="route('admin.petty-cash.edit', $entry)" data-test="edit">{{ __('Edit') }}</x-button>
        @endcan
    </x-top-bar>

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$entry->description">
            <x-slot:description><a href="{{ route('admin.petty-cash.holder', $entry->holder_id) }}" wire:navigate class="rounded-md hover:underline"><bdi>{{ $entry->holder->name }}</bdi></a> · {{ $entry->entry_date->translatedFormat('j F Y') }}</x-slot:description>
            @can('update', $entry)
                <x-button variant="link" size="sm" :href="route('admin.petty-cash.edit', $entry)" class="max-lg:hidden">{{ __('Edit') }}</x-button>
            @endcan
        </x-page-header>

        <section class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-raised" data-test="spending-card">
            <div class="flex items-start justify-between gap-3">
                <p class="font-latin text-[38px] font-extrabold tracking-[-1.2px]"><x-amount :cents="$entry->amount_cents" cents-class="text-[22px]" /></p>
                <x-petty-cash-chip :status="$entry->status" class="mt-1.5" />
            </div>

            @if ($entry->decided_at)
                <p class="text-[13.5px] leading-relaxed text-muted" data-test="decision">
                    @php($decision = ['name' => '<bdi>'.e($entry->decidedBy?->name ?? __('Deleted account')).'</bdi>', 'date' => e($entry->decided_at->timezone('Asia/Beirut')->translatedFormat('j M Y, H:i'))])
                    {!! $entry->status === PettyCashStatus::Approved ? __('Approved by :name, :date', $decision) : __('Rejected by :name, :date', $decision) !!}
                </p>
            @endif
            @if ($entry->status === PettyCashStatus::Rejected && filled($entry->rejection_reason))
                <p class="rounded-[14px] bg-segment/60 px-3.5 py-3 text-[14px] leading-relaxed text-fg-2 wrap-anywhere dark:bg-[#262626]" dir="auto" data-test="rejection-reason">{{ $entry->rejection_reason }}</p>
            @endif

            @can('decide', $entry)
                @if ($rejecting)
                    <form wire:submit="reject" class="flex flex-col gap-4 border-t border-line pt-4">
                        <flux:textarea wire:model="reason" :label="__('Why is it rejected?')" rows="2" required data-test="reason" />
                        <div class="flex items-center gap-2">
                            <x-button type="submit" icon="close" class="flex-1" wire:loading.attr="disabled" wire:target="reject" data-test="confirm-reject">{{ __('Reject') }}</x-button>
                            <x-button variant="link" wire:click="$set('rejecting', false)">{{ __('Cancel') }}</x-button>
                        </div>
                    </form>
                @else
                    <div class="grid grid-cols-2 gap-2.5">
                        <x-button variant="gold" icon="check" wire:click="approve" wire:loading.attr="disabled" wire:target="approve" data-test="approve">{{ __('Approve') }}</x-button>
                        <x-button icon="close" wire:click="$set('rejecting', true)" data-test="reject">{{ __('Reject') }}</x-button>
                    </div>
                    <p class="-mt-1 text-[13px] leading-relaxed text-muted">{{ __('Once approved it counts in the balance and can no longer be changed.') }}</p>
                @endif
            @endcan
        </section>

        <section class="flex flex-col gap-2.5" aria-labelledby="receipt-heading" data-test="receipts">
            <h2 id="receipt-heading" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Receipt (petty cash)') }}</h2>
            @if ($photos->isNotEmpty())
                <x-photo-gallery :photos="$photos" wire:key="receipt-photos-{{ $version }}" />
            @endif
            @if ($files->isNotEmpty())
                <div class="rounded-[20px] bg-surface px-4 py-1 shadow-hairline"><x-attachment-list :attachments="$files" /></div>
            @endif
        </section>
    </div>
</div>
