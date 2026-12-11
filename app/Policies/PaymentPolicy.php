<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Payments are recorded, edited and deleted by the admin only. Clients see their payments in their
 * property's history, and open their receipts; anyone else's receipt is a 404 for them.
 */
class PaymentPolicy
{
    /** The receipt voucher: the admin, or the client who owns the property. */
    public function view(User $user, Payment $payment): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }

        $ownerId = $payment->property()->value('owner_id');

        return $user->isClient() && $ownerId !== null && (int) $ownerId === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Payment $payment): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Payment $payment): bool
    {
        return $user->isAdmin();
    }
}
