<?php

namespace App\Support;

use App\Models\User;

class ReviewHistoryActor
{
    public const STAFF_LABEL = 'Akademik Kampus Telkom Surabaya';

    private const STUDENT_ACTIONS = [
        'created',
        'updated',
        'submitted',
        'resubmitted',
    ];

    private const STAFF_ROLES = [
        'Akademik',
        'admin',
        'Admin',
        'Petugas',
        'petugas',
        'Pemimpin',
        'pemimpin',
        'Pengamat',
        'pengamat',
    ];

    public static function displayName(?User $actor, string $action, bool $maskAdmin, ?string $fallback = null): ?string
    {
        if (! $maskAdmin) {
            return $actor?->name ?? $fallback;
        }

        if ($actor === null) {
            return $fallback;
        }

        if (self::isStaffEntry($actor, $action)) {
            return self::STAFF_LABEL;
        }

        return $actor->name;
    }

    public static function publicName(string $action, bool $attributed): ?string
    {
        return $attributed && ! in_array($action, self::STUDENT_ACTIONS, true) ? self::STAFF_LABEL : null;
    }

    public static function reviewerName(?User $reviewer, bool $maskAdmin, ?string $fallback = '-'): ?string
    {
        if ($reviewer === null) {
            return $fallback;
        }

        return $maskAdmin ? self::STAFF_LABEL : $reviewer->name;
    }

    private static function isStaffEntry(User $actor, string $action): bool
    {
        if (! in_array($action, self::STUDENT_ACTIONS, true)) {
            return true;
        }

        return $actor->hasAnyRole(self::STAFF_ROLES);
    }
}
