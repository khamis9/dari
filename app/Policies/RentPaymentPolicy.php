<?php

namespace App\Policies;

use App\Models\RentPayment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Rent payments are recorded, edited and deleted by the admin. The receipt voucher opens for the admin
 * and for the lease's tenant; anyone else (another tenant, the property's client) gets a 404.
 */
class RentPaymentPolicy
{
    public function view(User $user, RentPayment $payment): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }

        $tenantId = $payment->lease()->value('tenant_id');

        return $user->isTenant() && $tenantId !== null && (int) $tenantId === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, RentPayment $payment): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, RentPayment $payment): bool
    {
        return $user->isAdmin();
    }
}
