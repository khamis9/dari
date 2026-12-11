<?php

use App\Enums\Role;
use App\Livewire\Concerns\ManagesAccountAccess;
use App\Models\Property;
use App\Models\User;
use App\Support\AccountSetup;
use App\Support\WhatsApp;
use App\Validation\ClientRules;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
| Building contacts, on the admin's building page: a concierge (their own login, invited on WhatsApp
| like a client) and a representative (one of the building's clients, who keeps their client access).
| Both read the building's announcements and never see any money. Both optional, changeable any time.
*/
new class extends Component {
    use ManagesAccountAccess;

    public Property $building;

    /** "concierge" or "representative": the form open for adding or changing one, or none. */
    public ?string $editing = null;

    public string $conciergeName = '';
    public string $conciergePhone = '';
    public string $representativeId = '';

    public function mount(): void
    {
        $this->authorize('update', $this->building);
        abort_unless($this->building->isBuilding(), 404);
    }

    /** The building's clients: those who own one of its units, the only ones who can represent it. */
    #[Computed]
    public function clients()
    {
        return User::where('role', Role::Client)
            ->whereHas('properties', fn ($q) => $q->where('building_id', $this->building->id))
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);
    }

    public function edit(string $which): void
    {
        $this->authorize('update', $this->building);

        $this->resetValidation();
        $this->editing = in_array($which, ['concierge', 'representative'], true) ? $which : null;
        $this->conciergeName = '';
        $this->conciergePhone = '';
        $this->representativeId = (string) ($this->building->representative_id ?? '');
    }

    public function cancel(): void
    {
        $this->editing = null;
        $this->resetValidation();
    }

    /**
     * Add (or replace) the concierge by name and phone. A phone already known as a concierge's (of this
     * or another building, even deactivated) is that same person: their account is reused and reactivated.
     */
    public function saveConcierge(): void
    {
        $this->authorize('update', $this->building);

        $phone = User::normalizePhone($this->conciergePhone);
        $existing = $phone === '' ? null : User::where('phone', $phone)->first();

        if ($existing !== null && ! $existing->isConcierge()) {
            $this->addError('conciergePhone', $existing->isClient()
                ? __('This phone belongs to a client. To make them a building contact, mark them as the representative.')
                : __('This phone number is already used by another account.'));

            return;
        }

        $this->validate([
            'conciergeName' => ['required', 'string', 'max:255'],
            'conciergePhone' => ClientRules::phone($existing?->id),
        ], [], [
            'conciergeName' => __('Name'),
            'conciergePhone' => __('Phone'),
        ]);

        $previous = $this->building->concierge;

        $link = DB::transaction(function () use ($existing): ?string {
            $concierge = $existing ?? new User;
            $link = null;

            if ($existing === null) {
                $concierge->role = Role::Concierge;
                $concierge->phone = $this->conciergePhone;
                $concierge->username = User::uniqueUsernameFromPhone($this->conciergePhone, prefix: 'concierge');
                $concierge->password = str()->random(64);
            }

            $concierge->name = trim($this->conciergeName);
            $concierge->save();

            // New, or back after being removed everywhere: access comes with a new setup link.
            if ($existing === null || $concierge->isDeactivated()) {
                $concierge->forceFill(['deactivated_at' => null])->save();
                $link = AccountSetup::newLink($concierge);
            }

            $this->building->forceFill(['concierge_id' => $concierge->id])->save();

            return $link;
        });

        if ($previous !== null && $previous->id !== $this->building->concierge_id) {
            $this->release($previous);
        }

        $this->building->refresh();
        $this->editing = null;
        $this->inviteUrl = $link !== null ? WhatsApp::inviteUrl($this->building->concierge, $link) : null;
        $this->temporaryPassword = null;

        Flux::toast(variant: 'success', text: $link !== null ? __('Concierge added. Send them the invite on WhatsApp.') : __('Concierge saved.'));
    }

    public function removeConcierge(): void
    {
        $this->authorize('update', $this->building);

        $previous = $this->building->concierge;
        $this->building->forceFill(['concierge_id' => null])->save();

        if ($previous !== null) {
            $this->release($previous);
        }

        $this->building->refresh();
        $this->inviteUrl = null;
        $this->temporaryPassword = null;

        Flux::toast(variant: 'success', text: __('Concierge removed.'));
    }

    public function saveRepresentative(): void
    {
        $this->authorize('update', $this->building);

        $this->validate([
            'representativeId' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if (! $this->clients->contains('id', (int) $value)) {
                    $fail(__('Choose one of this building\'s clients.'));
                }
            }],
        ], [], ['representativeId' => __('Representative')]);

        $this->building->forceFill(['representative_id' => (int) $this->representativeId])->save();
        $this->building->refresh();
        $this->editing = null;

        Flux::toast(variant: 'success', text: __('Representative saved.'));
    }

    public function removeRepresentative(): void
    {
        $this->authorize('update', $this->building);

        $this->building->forceFill(['representative_id' => null])->save();
        $this->building->refresh();

        Flux::toast(variant: 'success', text: __('Representative removed.'));
    }

    /** A concierge who is no longer concierge of any building cannot log in any more. */
    private function release(User $concierge): void
    {
        if (! Property::where('concierge_id', $concierge->id)->exists()) {
            AccountSetup::deactivate($concierge);
        }
    }

    protected function accountUser(): User
    {
        return $this->building->concierge ?? abort(404);
    }

    protected function authorizeAccountAccess(): void
    {
        $this->authorize('update', $this->building);
        abort_if($this->building->concierge === null, 404);
    }
}; ?>

@php
    $concierge = $building->concierge;
    $representative = $building->representative;
@endphp

<section class="flex flex-col gap-3" aria-labelledby="building-contacts" data-test="building-contacts">
    <div>
        <h2 id="building-contacts" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Building contacts') }}</h2>
        <p class="mt-1 text-[13.5px] leading-relaxed text-muted">{{ __('They read this building\'s announcements. They never see any client\'s charges or payments.') }}</p>
    </div>

    <div class="grid gap-3 lg:grid-cols-2">
        {{-- Concierge --}}
        <div class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="concierge">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[12.5px] font-semibold text-muted">{{ __('Concierge') }}</p>
                    @if ($concierge)
                        <p class="mt-0.5 truncate text-[16px] font-bold"><bdi>{{ $concierge->name }}</bdi></p>
                        <p class="text-[13px] text-muted"><bdi dir="ltr">{{ User::displayPhone($concierge->phone) }}</bdi></p>
                    @else
                        <p class="mt-0.5 text-[14.5px] text-muted">{{ __('None') }}</p>
                    @endif
                </div>
                @if ($concierge)
                    <x-account-status :user="$concierge" />
                @endif
            </div>

            @if ($editing === 'concierge')
                <form wire:submit="saveConcierge" class="flex flex-col gap-4" data-test="concierge-form">
                    <flux:input wire:model="conciergeName" :label="__('Name')" required />
                    <flux:input wire:model="conciergePhone" :label="__('Phone')" type="tel" inputmode="tel" required dir="ltr"
                                :description="__('Lebanese number, or international with + and country code')" />
                    <div class="grid grid-cols-2 gap-2.5">
                        <x-button variant="link" type="button" wire:click="cancel">{{ __('Cancel') }}</x-button>
                        <x-button type="submit">{{ __('Save') }}</x-button>
                    </div>
                </form>
            @else
                @if ($concierge && $inviteUrl)
                    <div class="flex flex-col gap-3 rounded-[16px] bg-ok-tint p-3.5" data-test="invite-ready">
                        <p class="text-[13.5px] leading-relaxed text-fg">{{ __('Setup link ready. It works once and expires in :days days.', ['days' => AccountSetup::LINK_DAYS]) }}</p>
                        <x-button icon="whatsapp" :href="$inviteUrl" target="_blank" rel="noopener" class="w-full" data-test="send-invite">{{ __('Send invite on WhatsApp') }}</x-button>
                    </div>
                @endif

                @if ($concierge && $temporaryPassword)
                    <div class="flex flex-col gap-1.5 rounded-[16px] bg-gold-tint p-3.5" data-test="temporary-password">
                        <p class="text-[13px] font-semibold text-fg-2">{{ __('Temporary password') }}</p>
                        <p class="font-latin text-[22px] font-bold tracking-[2px] select-all" dir="ltr">{{ $temporaryPassword }}</p>
                        <p class="text-[13px] leading-relaxed text-fg-2">{{ __('Shown only once. Give it to them yourself; right after logging in they must create their own password.') }}</p>
                    </div>
                @endif

                <div class="flex flex-wrap gap-2">
                    @if ($concierge)
                        <x-button size="sm" wire:click="edit('concierge')" data-test="change-concierge">{{ __('Change') }}</x-button>
                        <x-button size="sm" variant="link" wire:click="removeConcierge" data-test="remove-concierge"
                                  wire:confirm="{{ __('Remove the concierge? If they are not the concierge of another building, they can no longer log in.') }}">{{ __('Remove') }}</x-button>
                        <x-button size="sm" variant="link" icon="share" wire:click="sendSetupLink" data-test="send-setup-link"
                                  wire:confirm="{{ __('Send a new setup link? Their current password and older links stop working and they are logged out.') }}">{{ __('Send new setup link') }}</x-button>
                        <x-button size="sm" variant="link" icon="key" wire:click="createTemporaryPassword" data-test="create-temporary-password"
                                  wire:confirm="{{ __('Create a temporary password instead? Setup links and the current password stop working and they are logged out.') }}">{{ __('Temporary password') }}</x-button>
                    @else
                        <x-button size="sm" icon="plus" wire:click="edit('concierge')" data-test="add-concierge">{{ __('Add concierge') }}</x-button>
                    @endif
                </div>
            @endif
        </div>

        {{-- Representative --}}
        <div class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="representative">
            <div class="min-w-0">
                <p class="text-[12.5px] font-semibold text-muted">{{ __('Building representative') }}</p>
                @if ($representative)
                    <p class="mt-0.5 truncate text-[16px] font-bold"><bdi>{{ $representative->name }}</bdi></p>
                    <p class="text-[13px] text-muted">{{ __('Client of this building') }}</p>
                @else
                    <p class="mt-0.5 text-[14.5px] text-muted">{{ __('None') }}</p>
                @endif
            </div>

            @if ($editing === 'representative')
                <form wire:submit="saveRepresentative" class="flex flex-col gap-4" data-test="representative-form">
                    <flux:select wire:model="representativeId" :label="__('Representative')" required>
                        <flux:select.option value="">{{ __('Choose a client') }}</flux:select.option>
                        @foreach ($this->clients as $client)
                            <flux:select.option :value="$client->id">{{ $client->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <div class="grid grid-cols-2 gap-2.5">
                        <x-button variant="link" type="button" wire:click="cancel">{{ __('Cancel') }}</x-button>
                        <x-button type="submit">{{ __('Save') }}</x-button>
                    </div>
                </form>
            @elseif ($this->clients->isEmpty() && ! $representative)
                <p class="text-[13.5px] text-muted">{{ __('Add units with their clients first: the representative is one of them.') }}</p>
            @else
                <div class="flex flex-wrap gap-2">
                    @if ($representative)
                        <x-button size="sm" wire:click="edit('representative')" data-test="change-representative">{{ __('Change') }}</x-button>
                        <x-button size="sm" variant="link" wire:click="removeRepresentative" data-test="remove-representative"
                                  wire:confirm="{{ __('Remove the representative? They keep their client access.') }}">{{ __('Remove') }}</x-button>
                    @else
                        <x-button size="sm" icon="plus" wire:click="edit('representative')" data-test="add-representative">{{ __('Choose representative') }}</x-button>
                    @endif
                </div>
            @endif
        </div>
    </div>
</section>
