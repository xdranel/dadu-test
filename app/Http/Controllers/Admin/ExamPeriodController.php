<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\Room;
use App\Models\RoomBookingRequest;
use App\Models\User;
use App\Services\ExamImportPreview;
use App\Services\ExamPublication;
use App\Services\ExamRoomAssignment;
use App\Support\ExamPlottingOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamPeriodController extends Controller
{
    public function index(Request $request, string $type): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ], ['q.*' => 'Pencarian maksimal 100 karakter.']);
        $search = trim($filters['q'] ?? '');
        $context = $this->context($request, $type);
        $period = $context['period'];
        $schedules = $period ? ExamClassSchedule::where('exam_period_id', $period->id)
            ->with('activeRoomBookings.room')
            ->withExists(['publishedSessions as is_visible_to_students' => fn ($query) => $query->visibleToStudents()])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $pattern = '%'.$search.'%';
                    $query->whereLike('course_name', $pattern)
                        ->orWhereLike('course_code', $pattern)
                        ->orWhereLike('course_class', $pattern);
                });
            })
            ->orderBy('course_code')->orderBy('course_class')->paginate(20)->withQueryString() : null;

        $rooms = $request->user()->can('exams_assign_room') && $schedules?->isNotEmpty()
            ? Room::where('status', 'Dapat Dipakai')->orderBy('room_code')->get(['id', 'room_code', 'capacity'])
            : collect();

        return view('exams.admin.index', $context + compact('search', 'schedules', 'rooms'));
    }

    public function assignRoom(Request $request, string $type, ExamClassSchedule $schedule, ExamRoomAssignment $assignment): RedirectResponse
    {
        $overrides = $request->validate([
            'room_1_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'room_2_id' => ['nullable', 'integer', 'exists:rooms,id'],
        ], [
            'room_1_id.*' => 'Pilih ruang pertama dari daftar yang tersedia.',
            'room_2_id.*' => 'Pilih ruang kedua dari daftar yang tersedia.',
        ]);
        $semester = $assignment->assign($request->user(), $type, $schedule, $overrides);

        return redirect()->route('admin.exams.period.'.$type, ['academic_period_id' => $semester])
            ->with('success', 'Ruang ujian ditetapkan dan tercatat di Peminjaman Ruangan.');
    }

    public function cancelRoomAssignment(Request $request, string $type, ExamClassSchedule $schedule, ExamRoomAssignment $assignment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Isi alasan pembatalan ruang ujian.',
            'reason.string' => 'Alasan pembatalan ruang ujian harus berupa teks.',
            'reason.max' => 'Alasan pembatalan ruang ujian maksimal 1.000 karakter.',
        ]);
        $semester = $assignment->cancel($request->user(), $type, $schedule, $data['reason']);

        return redirect()->route('admin.exams.period.'.$type, ['academic_period_id' => $semester])
            ->with('success', 'Penetapan ruang dibatalkan. Draft jadwal ujian tetap tersimpan.');
    }

    public function settings(Request $request, string $type): View
    {
        return view('exams.admin.period', $this->context($request, $type));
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

        $rows = $preview->preview($period, $data['file']->getRealPath());
        $drafts = [];
        $draftBytes = 0;
        $sourceRows = [];
        foreach ($rows as $row) {
            if ($row['errors'] !== [] || $row['status'] === 'Tanpa asesmen') {
                continue;
            }

            $values = $row['values'];
            $slotComplete = $row['date'] && $row['start'] && $row['end'];
            $draft = [
                'course_code' => $row['course_code'],
                'course_class' => $row['class'],
                'course_name' => $values['course_name'] ?? null,
                'proposed_starts_at' => $slotComplete ? $row['date'].' '.$row['start'] : null,
                'proposed_ends_at' => $slotComplete ? $row['date'].' '.$row['end'] : null,
                'preview_participants' => $row['participants'],
                'import_data' => array_map(fn ($value) => $value instanceof \DateTimeInterface
                    ? $value->format('Y-m-d H:i') : $value, $values),
            ];
            $draftBytes += strlen(serialize($draft));
            if ($draftBytes > 4 * 1024 * 1024) {
                throw ValidationException::withMessages(['file' => 'Data draft terlalu besar. Pisahkan jadwal menjadi beberapa file.']);
            }
            $drafts[] = $draft;
            $sourceRows[] = $row['row'];
        }

        $token = null;
        if ($drafts !== []) {
            $token = (string) Str::uuid();
            if (! Cache::put($this->draftCacheKey($request, $token), [
                'period_id' => $period->id,
                'type' => $type,
                'window' => $this->examWindow($period),
                'drafts' => $drafts,
                'source_rows' => $sourceRows,
            ], now()->addMinutes(20))) {
                throw ValidationException::withMessages(['file' => 'Pratinjau tidak dapat disiapkan. Coba unggah ulang file.']);
            }
        }

        return view('exams.admin.import-preview', [
            'rows' => $rows,
            'semester' => $semester,
            'title' => ExamPeriod::LABELS[$type],
            'type' => $type,
            'token' => $token,
            'draftCount' => count($drafts),
        ]);
    }

    public function confirmImport(Request $request, string $type, ExamRoomAssignment $assignment): RedirectResponse
    {
        $request->validate(['assign_rooms' => ['sometimes', 'boolean']], [
            'assign_rooms.boolean' => 'Pilihan penetapan ruang tidak valid.',
        ]);
        $assignRooms = $request->boolean('assign_rooms');
        abort_if($assignRooms && ! $request->user()->can('exams_assign_room'), 403);
        $token = $request->input('token');
        $list = route('admin.exams.period.'.$type);
        if (! is_string($token) || ! Str::isUuid($token)) {
            return redirect($list)->withErrors(['token' => 'Pratinjau tidak valid. Unggah ulang file RAW Master.']);
        }

        $key = $this->draftCacheKey($request, $token);
        $preview = Cache::get($key);
        if ($preview === null || $preview['type'] !== $type) {
            return redirect($list)->withErrors(['token' => 'Pratinjau tidak tersedia atau sudah kedaluwarsa. Unggah ulang file RAW Master.']);
        }

        [$academicPeriodId, $created, $completed, $candidates] = DB::transaction(function () use ($preview, $type, $assignRooms): array {
            $period = ExamPeriod::where('type', $type)->lockForUpdate()->find($preview['period_id']);
            if ($period === null || $this->examWindow($period) !== $preview['window']) {
                throw ValidationException::withMessages(['token' => 'Rentang pelaksanaan berubah. Unggah ulang file sebelum menyimpan draft.'])
                    ->redirectTo(route('admin.exams.period.'.$type, $period ? ['academic_period_id' => $period->academic_period_id] : []));
            }

            $created = $completed = 0;
            $candidates = [];
            foreach ($preview['drafts'] as $index => $draft) {
                $schedule = ExamClassSchedule::firstOrCreate([
                    'exam_period_id' => $period->id,
                    'course_code' => $draft['course_code'],
                    'course_class' => $draft['course_class'],
                ], $draft);
                if ($schedule->wasRecentlyCreated) {
                    $created++;
                } elseif (($schedule->lecturer_input !== null || $schedule->admin_input !== null) && $schedule->import_data === [] && ! $schedule->activeRoomBookings()->exists()) {
                    if ($schedule->proposed_starts_at || $schedule->proposed_ends_at
                        || ExamPlottingOptions::isNoAssessment($schedule->assessmentData()['assessment'] ?? null)) {
                        unset($draft['proposed_starts_at'], $draft['proposed_ends_at']);
                    }
                    $schedule->update($draft);
                    $completed++;
                } elseif (! $assignRooms || ! $this->canRetryImportedRoom($schedule, $draft)) {
                    continue;
                }

                if ($assignRooms && $schedule->usesPhysicalRoom()) {
                    $candidates[] = ['schedule' => $schedule, 'row' => $preview['source_rows'][$index] ?? null];
                }
            }

            return [$period->academic_period_id, $created, $completed, $candidates];
        }, 3);

        Cache::forget($key);
        $existing = count($preview['drafts']) - $created - $completed;

        $response = redirect()->route('admin.exams.period.'.$type, ['academic_period_id' => $academicPeriodId])
            ->with('success', "$created draft baru, $completed jadwal dilengkapi dari Excel, dan $existing jadwal dipertahankan.");

        if ($assignRooms) {
            $response->with('exam_import_rooms', $this->allocateImportedRooms($assignment, $request->user(), $type, $candidates));
        }

        return $response;
    }

    private function canRetryImportedRoom(ExamClassSchedule $schedule, array $draft): bool
    {
        return $schedule->lecturer_input === null && $schedule->admin_input === null
            && $schedule->import_data == $draft['import_data']
            && $schedule->proposed_starts_at?->format('Y-m-d H:i') === $draft['proposed_starts_at']
            && $schedule->proposed_ends_at?->format('Y-m-d H:i') === $draft['proposed_ends_at']
            && ! RoomBookingRequest::where('exam_class_schedule_id', $schedule->id)->where('booking_origin', 'exam')->exists();
    }

    private function allocateImportedRooms(ExamRoomAssignment $assignment, User $actor, string $type, array $candidates): array
    {
        // Reserve explicit rooms first so a recommendation cannot occupy a room already requested by Excel.
        $ordered = collect($candidates)->sortBy(function (array $candidate): array {
            $input = $candidate['schedule']->assessmentData();
            $explicit = count(array_filter([$input['room_1'] ?? '', $input['room_2'] ?? ''],
                fn ($value) => ! in_array(trim((string) $value), ['', '-'], true)));

            return [-$explicit, $candidate['row'] ?? 0];
        });
        $result = ['assigned' => 0, 'issues' => []];
        foreach ($ordered as ['schedule' => $schedule, 'row' => $row]) {
            try {
                $assignment->assign($actor, $type, $schedule, [], fromImport: true);
                $result['assigned']++;
            } catch (ValidationException $exception) {
                $result['issues'][] = ['row' => $row, 'code' => $schedule->course_code, 'class' => $schedule->course_class,
                    'message' => collect($exception->errors())->flatten()->implode(' ')];
            }
        }

        usort($result['issues'], fn (array $first, array $second) => $first['row'] <=> $second['row']);

        return $result;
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
            $period = $this->findPeriod($semester, $type);
            if ($period !== null) {
                $start = str_replace('T', ' ', $data['exam_starts_at']);
                $end = str_replace('T', ' ', $data['exam_ends_at']);
                $outside = RoomBookingRequest::where('booking_origin', 'exam')->where('status', 'approved')
                    ->whereIn('exam_class_schedule_id', ExamClassSchedule::where('exam_period_id', $period->id)->select('id'))
                    ->get(['start_date', 'start_time', 'end_date', 'end_time'])
                    ->contains(fn (RoomBookingRequest $booking) =>
                        $booking->start_date->toDateString().' '.substr($booking->start_time, 0, 5) < $start
                        || $booking->end_date->toDateString().' '.substr($booking->end_time, 0, 5) > $end);
                if ($outside) {
                    throw ValidationException::withMessages([
                        'exam_ends_at' => 'Rentang baru harus mencakup seluruh jadwal ujian yang sudah mendapat ruang.',
                    ]);
                }
            }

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

    public function publication(Request $request, string $type, ExamPublication $publication): RedirectResponse
    {
        $data = $request->validate([
            'academic_period_id' => ['required', 'integer', 'exists:academic_periods,id'],
            'published' => ['required', 'boolean'],
        ], [
            'academic_period_id.*' => 'Pilih semester akademik yang tersedia.',
            'published.*' => 'Pilih status publikasi yang valid.',
        ]);

        $result = $publication->change($data['academic_period_id'], $type, (bool) $data['published']);
        $message = $data['published']
            ? "{$result['published']} jadwal diterbitkan. {$result['skipped']} jadwal belum siap ditampilkan."
            : 'Publikasi jadwal ujian ditarik.';

        return $this->periodRedirect($type, $data['academic_period_id'], $message);
    }

    private function draftCacheKey(Request $request, string $token): string
    {
        return 'exam-import-preview:'.$request->user()->id.':'.$token;
    }

    private function examWindow(ExamPeriod $period): array
    {
        return [$period->getRawOriginal('exam_starts_at'), $period->getRawOriginal('exam_ends_at')];
    }

    private function context(Request $request, string $type): array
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

        return [
            'semesters' => $semesters,
            'semester' => $semester,
            'period' => $semester ? $this->findPeriod($semester, $type) : null,
            'type' => $type,
            'title' => ExamPeriod::LABELS[$type],
        ];
    }

    private function findPeriod(AcademicPeriod $semester, string $type): ?ExamPeriod
    {
        return ExamPeriod::where('academic_period_id', $semester->id)->where('type', $type)->first();
    }

    private function periodRedirect(string $type, int $semesterId, string $message): RedirectResponse
    {
        return redirect()->route('admin.exams.period.' . $type . '.settings', [
            'academic_period_id' => $semesterId,
        ])->with('success', $message);
    }
}
