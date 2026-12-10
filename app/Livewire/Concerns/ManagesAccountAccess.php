<?php

namespace App\Livewire\Concerns;

use App\Models\User;
use App\Support\AccountSetup;
use App\Support\WhatsApp;
use Flux\Flux;
use Livewire\Attributes\Locked;

/**
 * "Send new setup link" and its fallback "Temporary password", for the owner and admin pages.
 * The page defines accountUser() (whose access it is) and authorizeAccountAccess().
 */
trait ManagesAccountAccess
{
    /** wa.me link with the setup link just created, for "Send invite on WhatsApp". */
    #[Locked]
    public ?string $inviteUrl = null;

    /** The temporary password just created: shown once, never stored in plain text. */
    #[Locked]
    public ?string $temporaryPassword = null;

    abstract protected function accountUser(): User;

    abstract protected function authorizeAccountAccess(): void;

    /**
     * A link created by the page that added the account (flashed once, then gone).
     */
    protected function takeFlashedInvite(): void
    {
        $link = session()->pull('setup_link.'.$this->accountUser()->id);

        if (is_string($link)) {
            $this->inviteUrl = WhatsApp::inviteUrl($this->accountUser(), $link);
        }
    }

    public function sendSetupLink(): void
    {
        $this->authorizeAccountAccess();

        $user = $this->accountUser();
        $this->inviteUrl = WhatsApp::inviteUrl($user, AccountSetup::newLink($user));
        $this->temporaryPassword = null;

        Flux::toast(variant: 'success', text: __('New setup link ready. Older links no longer work.'));
    }

    public function createTemporaryPassword(): void
    {
        $this->authorizeAccountAccess();

        $this->temporaryPassword = AccountSetup::temporaryPassword($this->accountUser());
        $this->inviteUrl = null;
    }
}
