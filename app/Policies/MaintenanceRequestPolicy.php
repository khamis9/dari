<?php

namespace App\Policies;

use App\Enums\MaintenanceStatus;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Clients, tenants and building contacts send requests and follow those they may see
 * (MaintenanceRequest::visibleTo); any other is a 404 for them. The admin manages every request; the
 * building's concierge adds the photos of the work until it is closed.
 */
class MaintenanceRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, MaintenanceRequest $request): Response
    {
        return $user->isAdmin() || MaintenanceRequest::query()->visibleTo($user)->whereKey($request->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return ! $user->isAdmin();
    }

    /** Status, assignee, notes and cost. */
    public function update(User $user, MaintenanceRequest $request): bool
    {
        return $user->isAdmin();
    }

    /** The "before" and "after" photos. */
    public function addWorkPhotos(User $user, MaintenanceRequest $request): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isConcierge()
            && $request->status !== MaintenanceStatus::Closed
            && Property::query()->reportableBy($user)->whereKey($request->property_id)->exists();
    }
}
