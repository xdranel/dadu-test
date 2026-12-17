<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ExamPeriod;
use App\Services\ExamImportPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamPeriodController extends Controller
{
    public function index(Request $request, string $type): View
    {
        $selection = $request->validate([
            'academic_period_id' => ['sometimes', 'required', 'integer', 'exists:academic_periods,id'],
        ], [
            'academic_period_id.*' => 'Pilih semester akademik yang tersedia.',
        ]);

        $semesters = AcademicPeriod::latestPeriod()->get();
        $semester = isset($selection['academic_period_id'])
            ? $semesters->firstWhere('id', $selection['academic_period_id'])
            : $semesters->firstWhere('is_active', true);

        $period = $semester ? $this->findPeriod($semester, $type) : null;

        return view('exams.admin.period', [
            'semesters' => $semesters,
            'semester' => $semester,
            'period' => $period,
            'type' => $type,
            'title' => ExamPeriod::LABELS[$type],
        ]);
    }

    public function preview(Request $request, string $type, ExamImportPreview $preview): View
    {
        $data = $request->validate([
            'academic_period_id' => ['required', 'integer', 'exists:academic_periods,id'],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:20480'],
        ], [
            'academic_period_id.*' => 'Pilih semester akademik yang tersedia.',
            'file.required' => 'Pilih file RAW Master untuk ditinjau.',
            'file.file' => 'File RAW Master tidak dapat dibaca.',
            'file.mimes' => 'Gunakan file RAW Master dalam format XLSX.',
            'file.max' => 'Ukuran file RAW Master maksimal 20 MB.',
            'file.uploaded' => 'File RAW Master gagal diunggah.',
        ]);

        $semester = AcademicPeriod::findOrFail($data['academic_period_id']);
        $period = $this->findPeriod($semester, $type);
        if ($period === null) {
            throw ValidationException::withMessages([
                'file' => 'Simpan jadwal pelaksanaan untuk semester dan jenis ujian ini terlebih dahulu.',
            ]);
        }

        return view('exams.admin.import-preview', [
            'rows' => $preview->preview($period, $data['file']->getRealPath()),
            'semester' => $semester,
            'title' => ExamPeriod::LABELS[$type],
            'type' => $type,
        ]);
    }

    public function save(Request $request, string $type): RedirectResponse
    {
        $data = $request->validate([
            'academic_period_id' => ['required', 'integer', 'exists:academic_periods,id'],
            'plotting_starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'plotting_ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:plotting_starts_at'],
            'exam_starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'exam_ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:exam_starts_at'],
        ], [
            'academic_period_id.*' => 'Pilih semester akademik yang tersedia.',
            'required' => ':attribute wajib diisi.',
            'date_format' => ':attribute harus berupa tanggal dan jam yang valid.',
            'plotting_ends_at.after' => 'Waktu selesai plotting harus setelah waktu mulai plotting.',
            'exam_ends_at.after' => 'Waktu selesai ujian harus setelah waktu mulai ujian.',
        ], [
            'plotting_starts_at' => 'Waktu mulai plotting',
            'plotting_ends_at' => 'Waktu selesai plotting',
            'exam_starts_at' => 'Waktu mulai ujian',
            'exam_ends_at' => 'Waktu selesai ujian',
        ]);

        DB::transaction(function () use ($data, $type): void {
            $semester = AcademicPeriod::query()->lockForUpdate()->findOrFail($data['academic_period_id']);
            ExamPeriod::updateOrCreate(
                ['academic_period_id' => $semester->id, 'type' => $type],
                [
                    'plotting_starts_at' => $data['plotting_starts_at'],
                    'plotting_ends_at' => $data['plotting_ends_at'],
                    'exam_starts_at' => $data['exam_starts_at'],
                    'exam_ends_at' => $data['exam_ends_at'],
                ],
            );
        });

        return $this->periodRedirect($type, $data['academic_period_id'], 'Jadwal pelaksanaan ujian disimpan.');
    }

    public function publication(Request $request, string $type): RedirectResponse
    {
        $data = $request->validate([
            'academic_period_id' => ['required', 'integer', 'exists:academic_periods,id'],
            'published' => ['required', 'boolean'],
        ], [
            'academic_period_id.*' => 'Pilih semester akademik yang tersedia.',
            'published.*' => 'Pilih status publikasi yang valid.',
        ]);

        DB::transaction(function () use ($data, $type): void {
            $period = ExamPeriod::where('academic_period_id', $data['academic_period_id'])
                ->where('type', $type)->lockForUpdate()->firstOrFail();

            if ((bool) $data['published'] !== ($period->published_at !== null)) {
                $period->published_at = $data['published'] ? now() : null;
                $period->save();
            }
        });

        return $this->periodRedirect($type, $data['academic_period_id'], 'Status publikasi ujian diperbarui.');
    }

    private function findPeriod(AcademicPeriod $semester, string $type): ?ExamPeriod
    {
        return ExamPeriod::where('academic_period_id', $semester->id)->where('type', $type)->first();
    }

    private function periodRedirect(string $type, int $semesterId, string $message): RedirectResponse
    {
        return redirect()->route('admin.exams.period.' . $type, [
            'academic_period_id' => $semesterId,
        ])->with('success', $message);
    }
}
