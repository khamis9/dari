<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

/**
 * Expenses are managed by the admin only. An owner sees an expense only as the share charged to
 * one of their apartments (ChargePolicy).
 */
class ExpensePolicy
{
    public function view(User $user, Expense $expense): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Expense $expense): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $user->isAdmin();
    }
}
