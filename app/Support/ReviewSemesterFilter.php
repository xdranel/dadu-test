<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class ReviewSemesterFilter
{
    public static function rules(): array
    {
        return [
            'academic_period' => ['bail', 'nullable', 'string', function ($attribute, $value, $fail) {
                if (! in_array($value, ['all', 'unlinked'], true)
                    && (! ctype_digit($value) || ! AcademicPeriod::whereKey($value)->exists())) {
                    $fail('Pilih semester akademik yang tersedia.');
                }
            }],
            'period_scope' => ['nullable', Rule::in(['current', 'all', 'follow_up'])],
        ];
    }

    public static function normalizePeriod(array $input, bool $canReview): array
    {
        if (($input['period'] ?? null) === 'all') {
            unset($input['period']);
            if ($canReview) {
                $input['period_scope'] = 'all';
            }
        }

        return $input;
    }

    public static function resolve(array $filters): array
    {
        $active = AcademicPeriod::current();
        $hasPeriod = isset($filters['period']);
        $fallback = $active && ! $hasPeriod && ($filters['period_scope'] ?? null) !== 'follow_up' ? (string) $active->id : 'all';
        $semester = (string) ($filters['academic_period'] ?? $fallback);
        $sameAsActive = $active && $semester === (string) $active->id;
        $scope = $filters['period_scope'] ?? ($sameAsActive ? 'current' : 'all');

        $filters['academic_period'] = $semester;
        $filters['period_scope'] = $hasPeriod && $scope === 'current' ? 'all' : $scope;

        return $filters;
    }

    public static function apply(Builder $registrations, array $filters, Closure $stage): void
    {
        $semester = $filters['academic_period'] ?? 'all';
        if ($semester === 'unlinked') {
            $registrations->whereDoesntHave('period', fn (Builder $period) => $period->whereNotNull('academic_period_id'));
        } elseif ($semester !== 'all') {
            $registrations->whereHas('period', fn (Builder $period) => $period->where('academic_period_id', $semester));
        }

        if (in_array($scope = $filters['period_scope'] ?? 'all', ['current', 'follow_up'], true)) {
            $stage($registrations, $scope);
        }
    }

    public static function periods(Collection $periods, array $filters): Collection
    {
        $semester = $filters['academic_period'] ?? 'all';

        return match ($semester) {
            'all' => $periods,
            'unlinked' => $periods->whereNull('academic_period_id'),
            default => $periods->where('academic_period_id', (int) $semester),
        };
    }

    public static function semesterPeriods(Collection $periods, ?AcademicPeriod $semester, bool $history = false): Collection
    {
        if (! $semester) {
            return $periods;
        }

        return $periods->filter(fn ($period) => ((int) $period->academic_period_id === $semester->id) !== $history)->values();
    }

    public static function onlyCurrentSemester(Builder $periods): Builder
    {
        return $periods->where('academic_period_id', AcademicPeriod::active()->select('id')->limit(1));
    }

    public static function activeWindow(Builder $period): void
    {
        $at = now();
        $period->where(fn (Builder $window) => $window
            ->where(fn (Builder $registration) => $registration->where('is_active', true)
                ->where('open_at', '<=', $at)->where('close_at', '>=', $at))
            ->orWhere(fn (Builder $verification) => $verification->where('is_revision_active', true)
                ->where('revision_open_at', '<=', $at)->where('revision_close_at', '>=', $at)));
    }
}
