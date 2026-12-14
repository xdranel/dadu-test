<?php

namespace App\Services;

use App\Models\KerjaPraktikApplication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class KerjaPraktikReviewQuery
{
    public const STATUSES = [
        'diajukan' => 'Menunggu peninjauan',
        'diproses_akademik' => 'Diproses Akademik',
        'surat_diterbitkan' => 'Surat diterbitkan',
        'selesai' => 'Selesai',
        'ditolak' => 'Ditolak',
        'dibatalkan' => 'Dibatalkan',
    ];

    public function filters(Request $request): array
    {
        $values = Validator::make($request->all(), [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'study_program' => ['nullable', 'string', 'max:255'],
        ])->validate();

        foreach (['search', 'study_program'] as $key) {
            if (isset($values[$key])) $values[$key] = trim($values[$key]);
        }

        return array_filter($values, fn ($value) => $value !== null && $value !== '');
    }

    public function query(array $filters): Builder
    {
        return KerjaPraktikApplication::query()
            ->when(isset($filters['search']), function (Builder $query) use ($filters) {
                $term = $filters['search'];
                $query->where(fn (Builder $search) => $search->where('student_name', 'like', "%{$term}%")
                    ->orWhere('student_number', 'like', "%{$term}%")
                    ->orWhereHas('participants', fn ($participants) => $participants->where('student_name', 'like', "%{$term}%")
                        ->orWhere('student_number', 'like', "%{$term}%")));
            })
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['study_program']), fn (Builder $query) => $query->where('study_program', $filters['study_program']));
    }

    public function counts(array $filters): array
    {
        $byStatus = $this->query($filters)->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
        $total = (int) $byStatus->sum();

        return [
            'total' => $total,
            'waiting' => (int) ($byStatus['diajukan'] ?? 0) + (int) ($byStatus['diproses_akademik'] ?? 0),
            'approved' => (int) ($byStatus['surat_diterbitkan'] ?? 0) + (int) ($byStatus['selesai'] ?? 0),
            'revised' => (clone $this->query($filters))
                ->whereHas('documentReviews', fn (Builder $reviews) => $reviews->where('status', 'revision_requested'))
                ->count(),
            'rejected' => (int) ($byStatus['ditolak'] ?? 0),
        ];
    }
}
