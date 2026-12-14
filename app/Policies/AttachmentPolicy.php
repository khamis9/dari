<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\PettyCashEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;

/** Documents are the company's own: admins only, a 403 for anyone else. */
class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /** A petty cash receipt is only changed with its spending (the form checks who may). */
    public function delete(User $user, Attachment $attachment): bool
    {
        return $user->isAdmin() && Relation::getMorphedModel($attachment->attachable_type) !== PettyCashEntry::class;
    }
}
