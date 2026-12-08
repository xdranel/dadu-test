<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Services\GraduationExecution;
use App\Support\ReviewSemesterFilter;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GraduationPeriodController extends Controller
{
    public function index(Request $request)
    {
        $academicPeriods = AcademicPeriod::latestPeriod()->get();
        $currentAcademicPeriod = $academicPeriods->firstWhere('is_active', true);
        $showPeriodHistory = $currentAcademicPeriod && $request->boolean('history');
        $unlinkedPeriodCount = $currentAcademicPeriod ? GraduationPeriod::whereNull('academic_period_id')->count() : 0;
        $periods = ReviewSemesterFilter::semesterPeriods(
            GraduationPeriod::with('academicPeriod')->orderByDesc('open_at')->orderByDesc('id')->get(),
            $currentAcademicPeriod,
            $showPeriodHistory
        );

        return view('graduation_periods.index', compact('periods', 'academicPeriods', 'currentAcademicPeriod', 'showPeriodHistory', 'unlinkedPeriodCount'));
    }

    private function values(Request $request): array
    {
        $values = $request->validate([
            'academic_period_id' => [
                ($request->isMethod('POST') || $request->has('academic_period_id')) && AcademicPeriod::query()->exists()
                    ? 'required' : 'nullable',
                'integer', 'exists:academic_periods,id',
            ],
            'name' => 'required|string|max:255', 'open_at' => 'required|date', 'close_at' => 'required|date|after:open_at',
            'revision_open_at' => 'required|date', 'revision_close_at' => 'required|date|after:revision_open_at',
            'is_active' => 'sometimes|boolean', 'is_revision_active' => 'sometimes|boolean', 'show_to_students' => 'sometimes|boolean',
            'description' => 'nullable|string',
        ]);
        foreach (['is_active', 'is_revision_active', 'show_to_students'] as $flag) {
            $values[$flag] = $request->boolean($flag);
        }

        return $values;
    }

    public function store(Request $request)
    {
        $values = $this->values($request);
        DB::transaction(function () use ($values) {
            AcademicPeriod::orderBy('id')->lockForUpdate()->get();
            $period = GraduationPeriod::create($values);
            if ($first = GraduationExecution::firstPeriod($period->academic_period_id)) {
                GraduationRegistration::where('outcome_academic_period_id', $period->academic_period_id)
                    ->whereNull('execution_period_id')->where('execution_result', 'pending')
                    ->update(['execution_period_id' => $first->id, 'execution_version' => DB::raw('execution_version + 1')]);
            }
        }, 3);

        return back()->with('success', 'Periode pendaftaran yudisium berhasil ditambahkan.');
    }

    public function update(Request $request, GraduationPeriod $period)
    {
        $values = $this->values($request);
        DB::transaction(function () use ($period, $values) {
            AcademicPeriod::orderBy('id')->lockForUpdate()->get();
            $locked = GraduationPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
            if (array_key_exists('academic_period_id', $values) && (int) $values['academic_period_id'] !== (int) $locked->academic_period_id
                && ($locked->executionSetting()->exists() || GraduationRegistration::where('execution_period_id', $locked->id)->exists())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['academic_period_id' => 'Periode yang sudah digunakan untuk pelaksanaan tidak dapat dipindahkan semester.']);
            }
            $locked->update($values);
        }, 3);

        return back()->with('success', 'Periode pendaftaran yudisium berhasil diperbarui.');
    }

    public function setActive(GraduationPeriod $period)
    {
        $period->update(['is_active' => true]);

        return back()->with('success', "Periode '{$period->name}' berhasil diaktifkan.");
    }

    public function destroy(GraduationPeriod $period)
    {
        try {
            $deleted = DB::transaction(function () use ($period) {
                $period = GraduationPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
                foreach (['graduation_registrations', 'graduation_registration_drafts'] as $table) {
                    if (! Schema::hasTable($table)) {
                        continue;
                    }
                    if (Schema::hasColumn($table, 'graduation_period_id') && DB::table($table)->where('graduation_period_id', $period->id)->exists()) {
                        return false;
                    }
                    if (Schema::hasColumn($table, 'graduation_period') && DB::table($table)->where('graduation_period', $period->name)->exists()) {
                        return false;
                    }
                }

                return $period->delete();
            });
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $deleted = false;
        }

        return $deleted ? back()->with('success', 'Periode pendaftaran yudisium berhasil dihapus.')
            : back()->with('error', 'Periode masih digunakan oleh pengajuan atau draft dan tidak dapat dihapus.');
    }
}
