<?php

namespace App\Support;

use App\Models\User;
use App\Services\LecturerProgramAccess;

final class RoomBookingAccess
{
    public const LECTURER_PERMISSION = 'room_booking_borrow_lecturer';

    public static function canUse(User $user, string $permission): bool
    {
        return self::canBorrow($user) && ($user->can($permission)
            || ($user->hasRole('Pelaksana') && $user->can(self::LECTURER_PERMISSION)
                && app(LecturerProgramAccess::class)->lecturerFor($user) !== null));
    }

    /** Eligibility only; each action must still check its own permission. */
    public static function canBorrow(User $user): bool
    {
        if ($user->hasAnyRole(['Akademik', 'admin'])) {
            return true;
        }

        return $user->hasRole('Pelaksana') && ($user->isSsoAccount()
            || (app()->environment(['local', 'testing', 'staging']) && $user->isManualAccount()));
    }
}
