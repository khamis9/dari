<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

/**
 * Payments are recorded, edited and deleted by the admin only. Owners see their payments in their
 * apartment's history (ApartmentPolicy::view).
 */
class PaymentPolicy
{
    public function update(User $user, Payment $payment): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Payment $payment): bool
    {
        return $user->isAdmin();
    }
}
