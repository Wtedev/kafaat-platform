<?php

namespace App\Support;

use App\Models\User;

/**
 * The staff operations log opens only for the accounts in config/staff_operations.php.
 */
final class StaffOperationsAccess
{
    public static function allows(?User $user): bool
    {
        return $user instanceof User
            && $user->is_active
            && $user->isAdminOrStaff()
            && in_array(strtolower(trim((string) $user->email)), (array) config('staff_operations.viewers', []), true);
    }
}
