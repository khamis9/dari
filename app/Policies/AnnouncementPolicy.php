<?php

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * The admin writes announcements. A client reads those of the buildings where they own a unit
 * and their own personal ones; a building contact reads those of their buildings. Any other
 * announcement is a 404 for them.
 */
class AnnouncementPolicy
{
    public function view(User $user, Announcement $announcement): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }

        $visible = ($user->isClient() && Announcement::query()->visibleTo($user)->whereKey($announcement->id)->exists())
            || (($user->isClient() || $user->isConcierge()) && Announcement::query()->forContact($user)->whereKey($announcement->id)->exists());

        return $visible ? Response::allow() : Response::denyAsNotFound();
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
