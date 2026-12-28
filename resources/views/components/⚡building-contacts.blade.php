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
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
| Building contacts, on the admin's building page, all optional and changeable any time:
| - a concierge (their own login, invited on WhatsApp like a client);
| - the responsible appointed by the company ("representative" in the code): one of the building's clients, who keeps
|   their client access;
| - the responsible of the owners' union: added by name and phone. A client keeps their one account and gets this on
|   top of it; anyone else gets a login and the WhatsApp invite.
| The first two never see any money. The last one sees this building's accounts only while the switch here is on.
*/
new class extends Component {
    use ManagesAccountAccess;

    public Property $building;

    /** "concierge", "representative" or "union": the form open for adding or changing one, or none. */
    public ?string $editing = null;

    public string $conciergeName = '';
    public string $conciergePhone = '';
    public string $representativeId = '';
    public string $unionName = '';
    public string $unionPhone = '';

    /** "Can see the building's accounts": saved as soon as it is switched. */
    public bool $seesAccounts = false;

    /** Who the switch on this page is about: it never applies to someone put in their place since. */
    #[Locked]
    public ?int $switchFor = null;

    /** wa.me link with the setup link just created for the owners' union responsible. */
    #[Locked]
    public ?string $unionInviteUrl = null;

    public function mount(): void
    {
        $this->authorize('update', $this->building);
        abort_unless($this->building->isBuilding(), 404);
        $this->syncSwitch();
    }

    /** The building's clients: those who own one of its units, the only ones the company can appoint. */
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
        $this->editing = in_array($which, ['concierge', 'representative', 'union'], true) ? $which : null;
        $this->conciergeName = '';
        $this->conciergePhone = '';
        $this->unionName = '';
        $this->unionPhone = '';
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
                ? __('This phone belongs to a client, who cannot be the building keeper. Choose them as one of the two responsibles instead.')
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
                $concierge->username = User::uniqueUsernameFromPhone($this->conciergePhone, prefix: 'keeper');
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

        Flux::toast(variant: 'success', text: $link !== null ? __('Building keeper added. Send them the invite on WhatsApp.') : __('Building keeper saved.'));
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

        Flux::toast(variant: 'success', text: __('Building keeper removed.'));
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
        ], [], ['representativeId' => __('Client')]);

        $this->building->forceFill(['representative_id' => (int) $this->representativeId])->save();
        $this->building->refresh();
        $this->editing = null;

        Flux::toast(variant: 'success', text: __('Building responsible, appointed by the company: saved.'));
    }

    public function removeRepresentative(): void
    {
        $this->authorize('update', $this->building);

        $this->building->forceFill(['representative_id' => null])->save();
        $this->building->refresh();

        Flux::toast(variant: 'success', text: __('Building responsible, appointed by the company: removed.'));
    }

    /**
     * Add (or replace) the owners' union responsible by name and phone. The phone of a client, or of someone already
     * responsible for a building, is that same person: they keep their one account. A client also keeps their name and
     * password, and is not invited (a setup link would end the password they have).
     */
    public function saveUnion(): void
    {
        $this->authorize('update', $this->building);

        $phone = User::normalizePhone($this->unionPhone);
        $existing = $phone === '' ? null : User::where('phone', $phone)->first();

        if ($existing !== null && ! $existing->isClient() && ! $existing->isUnionResponsible()) {
            $this->addError('unionPhone', __('This phone number is already used by another account.'));

            return;
        }

        $this->validate([
            'unionName' => ['required', 'string', 'max:255'],
            'unionPhone' => ClientRules::phone($existing?->id),
        ], [], [
            'unionName' => __('Name'),
            'unionPhone' => __('Phone'),
        ]);

        $previous = $this->building->unionResponsible;

        $link = DB::transaction(function () use ($existing, $previous): ?string {
            $person = $existing ?? new User;
            $link = null;

            if ($existing === null) {
                $person->role = Role::UnionResponsible;
                $person->phone = $this->unionPhone;
                $person->username = User::uniqueUsernameFromPhone($this->unionPhone, prefix: 'responsible');
                $person->password = str()->random(64);
            }

            if (! $person->isClient()) {
                $person->name = trim($this->unionName);
                $person->save();

                // New, or back after being removed everywhere: access comes with a new setup link.
                if ($existing === null || $person->isDeactivated()) {
                    $person->forceFill(['deactivated_at' => null])->save();
                    $link = AccountSetup::newLink($person);
                }
            }

            $this->building->forceFill([
                'union_responsible_id' => $person->id,
                // Seeing the accounts was given to the person before, not to this one.
                ...($previous?->id === $person->id ? [] : ['union_sees_accounts' => false]),
            ])->save();

            return $link;
        });

        if ($previous !== null && $previous->id !== $this->building->union_responsible_id) {
            $this->release($previous);
        }

        $this->building->refresh();
        $this->syncSwitch();
        $this->editing = null;
        $this->unionInviteUrl = $link !== null ? WhatsApp::inviteUrl($this->building->unionResponsible, $link) : null;

        Flux::toast(variant: 'success', text: match (true) {
            $link !== null => __('Building responsible, owners\' union: added. Send them the invite on WhatsApp.'),
            $this->building->unionResponsible->isClient() => __('Building responsible, owners\' union: saved. They are already a client and keep the same account.'),
            default => __('Building responsible, owners\' union: saved.'),
        });
    }

    public function removeUnion(): void
    {
        $this->authorize('update', $this->building);

        $previous = $this->building->unionResponsible;
        $this->building->forceFill(['union_responsible_id' => null, 'union_sees_accounts' => false])->save();

        if ($previous !== null) {
            $this->release($previous);
        }

        $this->building->refresh();
        $this->syncSwitch();
        $this->unionInviteUrl = null;

        Flux::toast(variant: 'success', text: __('Building responsible, owners\' union: removed.'));
    }

    public function updatedSeesAccounts(): void
    {
        $this->authorize('update', $this->building);

        // Replaced or removed meanwhile (another admin, another tab): show how it is now, change nothing.
        if ($this->switchFor === null || $this->building->union_responsible_id !== $this->switchFor) {
            $this->syncSwitch();

            return;
        }

        $this->building->forceFill(['union_sees_accounts' => $this->seesAccounts])->save();

        Flux::toast(variant: 'success', text: $this->seesAccounts
            ? __('They can now see this building\'s accounts.')
            : __('They can no longer see this building\'s accounts.'));
    }

    private function syncSwitch(): void
    {
        $this->switchFor = $this->building->union_responsible_id;
        $this->seesAccounts = $this->building->union_sees_accounts === true;
    }

    /**
     * Someone who is no longer the contact of any building cannot log in any more. Never a client: they keep their
     * own account.
     */
    private function release(User $contact): void
    {
        $column = match (true) {
            $contact->isConcierge() => 'concierge_id',
            $contact->isUnionResponsible() => 'union_responsible_id',
            default => null,
        };

        if ($column !== null && ! Property::where($column, $contact->id)->exists()) {
            AccountSetup::deactivate($contact);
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
    $union = $building->unionResponsible;
@endphp

<section class="flex flex-col gap-3" aria-labelledby="building-contacts" data-test="building-contacts">
    <div>
        <h2 id="building-contacts" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Building contacts') }}</h2>
        <p class="mt-1 text-[13.5px] leading-relaxed text-muted">{{ __('They read this building\'s announcements. None of them sees any amount, except the owners\' union\'s responsible when you turn it on.') }}</p>
    </div>

    <div class="grid items-start gap-3 lg:grid-cols-2 xl:grid-cols-3">
        {{-- Concierge --}}
        <div class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="concierge">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[12.5px] font-semibold text-muted">{{ __('Building keeper') }}</p>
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
                    <x-phone-input wire:model="conciergePhone" :label="__('Phone')"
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
                                  wire:confirm="{{ __('Remove the building keeper? If they are not the keeper of another building, they can no longer log in.') }}">{{ __('Remove') }}</x-button>
                        <x-button size="sm" variant="link" icon="share" wire:click="sendSetupLink" data-test="send-setup-link"
                                  wire:confirm="{{ __('Send a new setup link? Their current password and older links stop working and they are logged out.') }}">{{ __('Send new setup link') }}</x-button>
                        <x-button size="sm" variant="link" icon="key" wire:click="createTemporaryPassword" data-test="create-temporary-password"
                                  wire:confirm="{{ __('Create a temporary password instead? Setup links and the current password stop working and they are logged out.') }}">{{ __('Temporary password') }}</x-button>
                    @else
                        <x-button size="sm" icon="plus" wire:click="edit('concierge')" data-test="add-concierge">{{ __('Add building keeper') }}</x-button>
                    @endif
                </div>
            @endif
        </div>

        {{-- Responsible appointed by the company --}}
        <div class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="representative">
            <div class="min-w-0">
                <p class="text-[12.5px] leading-snug font-semibold text-muted">{{ __('Building responsible, appointed by the company') }}</p>
                @if ($representative)
                    <p class="mt-0.5 truncate text-[16px] font-bold"><bdi>{{ $representative->name }}</bdi></p>
                    <p class="text-[13px] text-muted">{{ __('Client of this building') }}</p>
                @else
                    <p class="mt-0.5 text-[14.5px] text-muted">{{ __('None') }}</p>
                @endif
            </div>

            @if ($editing === 'representative')
                <form wire:submit="saveRepresentative" class="flex flex-col gap-4" data-test="representative-form">
                    <x-picker wire:model="representativeId" :label="__('Client')" :placeholder="__('Choose a client')" required
                              :options="$this->clients->map(fn ($client) => ['value' => $client->id, 'label' => $client->name])" />
                    <div class="grid grid-cols-2 gap-2.5">
                        <x-button variant="link" type="button" wire:click="cancel">{{ __('Cancel') }}</x-button>
                        <x-button type="submit">{{ __('Save') }}</x-button>
                    </div>
                </form>
            @elseif ($this->clients->isEmpty() && ! $representative)
                <p class="text-[13.5px] text-muted">{{ __('Add units with their clients first: the company appoints one of them.') }}</p>
            @else
                <div class="flex flex-wrap gap-2">
                    @if ($representative)
                        <x-button size="sm" wire:click="edit('representative')" data-test="change-representative">{{ __('Change') }}</x-button>
                        <x-button size="sm" variant="link" wire:click="removeRepresentative" data-test="remove-representative"
                                  wire:confirm="{{ __('Remove the building responsible, appointed by the company? They keep their client access.') }}">{{ __('Remove') }}</x-button>
                    @else
                        <x-button size="sm" icon="plus" wire:click="edit('representative')" data-test="add-representative">{{ __('Choose a client') }}</x-button>
                    @endif
                </div>
            @endif
        </div>

        {{-- Responsible of the owners' union --}}
        <div class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="union-responsible">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[12.5px] leading-snug font-semibold text-muted">{{ __('Building responsible, owners\' union') }}</p>
                    @if ($union)
                        <a href="{{ $union->isClient() ? route('admin.clients.show', $union) : route('admin.responsibles.show', $union) }}" wire:navigate data-test="union-page"
                           class="-mt-1 -mb-2 flex min-h-11 w-fit max-w-full items-center rounded-md text-[16px] font-bold underline decoration-border underline-offset-4 hover:decoration-fg"><bdi class="truncate">{{ $union->name }}</bdi></a>
                        <p class="mt-0.5 text-[13px] text-muted"><bdi dir="ltr">{{ User::displayPhone($union->phone) }}</bdi>@if ($union->isClient()) · {{ __('Also a client') }}@endif</p>
                    @else
                        <p class="mt-0.5 text-[14.5px] text-muted">{{ __('None') }}</p>
                    @endif
                </div>
                @if ($union)
                    <x-account-status :user="$union" />
                @endif
            </div>

            @if ($editing === 'union')
                <form wire:submit="saveUnion" class="flex flex-col gap-4" data-test="union-form">
                    <flux:input wire:model="unionName" :label="__('Name')" required />
                    <x-phone-input wire:model="unionPhone" :label="__('Phone')"
                                :description="__('A client\'s phone works too: they keep their account and get this on top of it.')" />
                    <div class="grid grid-cols-2 gap-2.5">
                        <x-button variant="link" type="button" wire:click="cancel">{{ __('Cancel') }}</x-button>
                        <x-button type="submit">{{ __('Save') }}</x-button>
                    </div>
                </form>
            @else
                @if ($union && $unionInviteUrl)
                    <div class="flex flex-col gap-3 rounded-[16px] bg-ok-tint p-3.5" data-test="union-invite-ready">
                        <p class="text-[13.5px] leading-relaxed text-fg">{{ __('Setup link ready. It works once and expires in :days days.', ['days' => AccountSetup::LINK_DAYS]) }}</p>
                        <x-button icon="whatsapp" :href="$unionInviteUrl" target="_blank" rel="noopener" class="w-full" data-test="send-union-invite">{{ __('Send invite on WhatsApp') }}</x-button>
                    </div>
                @endif

                @if ($union)
                    <label class="flex min-h-14 cursor-pointer items-center justify-between gap-3 rounded-[16px] bg-segment/60 px-3.5 py-2.5">
                        <span class="min-w-0">
                            <span class="block text-[14px] font-semibold">{{ __('Can see the building\'s accounts') }}</span>
                            <span class="mt-0.5 block text-[12.5px] leading-relaxed text-muted">{{ __('Expenses, payments and what each unit owes in this building, read only.') }}</span>
                        </span>
                        <flux:switch wire:model.live="seesAccounts" :aria-label="__('Can see the building\'s accounts')" class="dark:data-checked:bg-gold!" data-test="union-sees-accounts" />
                    </label>
                @endif

                <div class="flex flex-wrap gap-2">
                    @if ($union)
                        <x-button size="sm" wire:click="edit('union')" data-test="change-union">{{ __('Change') }}</x-button>
                        <x-button size="sm" variant="link" wire:click="removeUnion" data-test="remove-union"
                                  wire:confirm="{{ $union->isClient()
                                      ? __('Remove the building responsible, owners\' union? They keep their client access.')
                                      : __('Remove the building responsible, owners\' union? If they are not responsible for another building, they can no longer log in.') }}">{{ __('Remove') }}</x-button>
                    @else
                        <x-button size="sm" icon="plus" wire:click="edit('union')" data-test="add-union">{{ __('Add') }}</x-button>
                    @endif
                </div>
            @endif
        </div>
    </div>
</section>
