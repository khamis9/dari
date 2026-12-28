<?php

use App\Livewire\Concerns\ManagesAccountAccess;
use App\Models\User;
use App\Support\Portfolio;
use App\Support\WhatsApp;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| An owners' union responsible who is not a client: their login access (setup link on WhatsApp, or a temporary
| password) and their portfolio, the same as on their own home. For a client it is on the client's page. They are added,
| replaced and removed from Building contacts on each building's page.
*/
new #[Title('Building responsible, owners\' union')] class extends Component {
    use ManagesAccountAccess;

    public User $responsible;

    public function mount(User $responsible): void
    {
        $this->authorize('manageResponsible', $responsible);

        $this->responsible = $responsible;
    }

    #[Computed]
    public function portfolio(): Portfolio
    {
        return Portfolio::of($this->responsible);
    }

    protected function accountUser(): User
    {
        return $this->responsible;
    }

    protected function authorizeAccountAccess(): void
    {
        $this->authorize('manageResponsible', $this->responsible);
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.home')" :label="__('Properties')"
               :crumbs="[[__('Properties'), route('admin.home')], [$responsible->name, null]]" />

    <x-page-header :title="$responsible->name" :description="__('Building responsible, owners\' union')" class="mb-5 max-lg:hidden" />

    <div class="flex flex-col gap-[18px] pt-1 lg:gap-5 lg:pt-0 xl:grid xl:grid-cols-[minmax(0,1fr)_minmax(0,380px)] xl:items-start">
        <h1 class="sr-only lg:hidden">{{ $responsible->name }}</h1>

        <x-portfolio :portfolio="$this->portfolio" admin />

        <div class="flex flex-col gap-3">
            <x-account-access :user="$responsible" :invite-url="$inviteUrl" :temporary-password="$temporaryPassword" />
            <x-button icon="whatsapp" variant="link" :href="WhatsApp::chatUrl($responsible)" target="_blank" rel="noopener" class="self-start">{{ __('Open WhatsApp chat') }}</x-button>
        </div>
    </div>
</div>
