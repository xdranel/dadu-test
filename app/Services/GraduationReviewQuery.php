<?php

namespace App\Services;

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Support\GraduationRequirements;
use App\Support\ReviewSemesterFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GraduationReviewQuery
{
    public const STATUSES = ['submitted' => 'Menunggu peninjauan', 'needs_review' => 'Perlu revisi',
        'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

    public function __construct(private GraduationProgramAccess $programAccess) {}

    public function filters(Request $request, bool $canReview = true): array
    {
        $values = validator(ReviewSemesterFilter::normalizePeriod($request->all(), $canReview), ['search' => ['nullable', 'string', 'max:100'],
            'period' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'honors' => ['nullable', Rule::in(['all', 'yes', 'no'])],
            'criteria' => ['nullable', Rule::in(array_keys(GraduationRequirements::criteriaLabels()))],
            'page' => ['sometimes', 'integer', 'min:1']] + ($canReview ? ['study_program' => ['nullable', 'string', 'max:255']] + ReviewSemesterFilter::rules() : []))->validate();
        unset($values['page']);
        foreach (['search', 'study_program', 'period'] as $key) {
            if (isset($values[$key])) {
                $values[$key] = trim($values[$key]);
            }
        }
        if (($values['honors'] ?? null) === 'all') {
            unset($values['honors']);
        }
        if (isset($values['period']) && ctype_digit($values['period'])) {
            $values['period'] = GraduationPeriod::whereKey($values['period'])->value('public_id') ?? $values['period'];
        }

        return array_filter($values, fn ($value) => $value !== null && $value !== '');
    }

    public function query(array $filters, ?string $program = null): Builder
    {
        $query = GraduationRegistration::query();
        if ($program !== null) {
            $this->programAccess->scope($query, $program);
        }
        ReviewSemesterFilter::apply($query, $filters, function (Builder $registrations, string $scope): void {
            if ($scope === 'current') {
                $registrations->whereHas('period', ReviewSemesterFilter::activeWindow(...));
            } elseif ($scope === 'follow_up') {
                $registrations->whereIn('status', ['submitted', 'needs_review']);
            }
        });
        if (isset($filters['search'])) {
            $term = $filters['search'];
            $query->where(fn (Builder $q) => $q->where('student_name', 'like', '%'.$term.'%')->orWhere('student_number', 'like', '%'.$term.'%'));
        }
        if (isset($filters['period'])) {
            $period = (string) $filters['period'];
            if (str_starts_with($period, 'legacy:')) {
                $query->where('graduation_period', substr($period, 7))->whereNull('graduation_period_id');
            } elseif (ctype_digit($period)) {
                $query->where('graduation_period_id', (int) $period);
            } elseif (Str::isUuid($period)) {
                $query->whereHas('period', fn (Builder $periods) => $periods->where('public_id', $period));
            } else {
                $query->where('graduation_period', $period)->whereNull('graduation_period_id');
            }
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['study_program'])) {
            $query->where('study_program', $filters['study_program']);
        }
        if (($filters['honors'] ?? null) === 'yes') {
            $query->whereIn('honors_predicate', ['cumlaude', 'summa_cumlaude']);
        }
        if (($filters['honors'] ?? null) === 'no') {
            $query->where(fn (Builder $q) => $q->whereNull('honors_predicate')->orWhereIn('honors_predicate', ['', 'none']));
        }
        if (isset($filters['criteria'])) {
            if ($filters['criteria'] === 'journal') {
                $query->whereIn('predicate_criteria', ['journal', 'publikasi']);
            } else {
                $query->where('predicate_criteria', $filters['criteria']);
            }
        }

        return $query;
    }

    public function counts(array $filters, ?string $program = null): array
    {
        $rows = $this->query($filters, $program)->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $counts = ['total' => 0] + array_fill_keys(array_keys(self::STATUSES), 0);
        foreach ($rows as $status => $count) {
            $counts[$status] = (int) $count;
            $counts['total'] += (int) $count;
        }

        return $counts;
    }
}
