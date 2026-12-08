<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * The admin writes announcements. An owner reads those of the buildings where they own an
 * apartment; any other announcement is a 404 for them.
 */
class AnnouncementPolicy
{
    public function view(User $user, Announcement $announcement): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }

        return $user->isOwner() && $user->apartments()->where('building_id', $announcement->building_id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Announcement $announcement): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Announcement $announcement): bool
    {
        return $user->isAdmin();
    }
}
