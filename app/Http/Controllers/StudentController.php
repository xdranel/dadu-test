<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use App\Models\Student;
use App\Models\AcademicPeriod;
use App\Constants\ProdiList;
use App\Services\MasterDataApiService;
use App\Jobs\ProcessCampusScraping;
use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use Illuminate\Http\Request;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use App\Models\User;
use Rap2hpoutre\FastExcel\FastExcel;

class StudentController extends Controller
{
    use AuthorizesRequests;
    public function __construct(private MasterDataApiService $masterData) {}

    public function index(Request $request)
    {
        $hasFilter = $request->hasAny(['prodi', 'angkatan', 'search']);

        $students = $hasFilter
            ? Student::query()
                ->with('tak')
                ->with(['academicProfile', 'skpi'])
                ->with(['courseIssues', 'sidangTingkat', 'bppPayment'])
                ->with(['eprts' => fn($q) => $q
                    ->where(fn($rows) => $rows->whereNull('category')->orWhere('category', ''))
                    ->whereNotNull('total_score')
                    ->where('total_score', '>=', 0)
                    ->where(fn($rows) => $rows->whereNull('test_date')->orWhereDate('test_date', '<=', today()))])
                ->when($request->filled('prodi'), fn($q) =>
                    $q->where('study_program', $request->prodi)
                )
                ->when($request->filled('angkatan'), fn($q) =>
                    $q->where('academic_year', $request->angkatan)
                )
                ->when($request->filled('search'), fn($q) =>
                    $q->where(function ($inner) use ($request) {
                        $inner->where('name', 'like', "%{$request->search}%")
                            ->orWhere('student_number', 'like', "%{$request->search}%");
                    })
                )
                ->latest()
                ->paginate(15)
                ->withQueryString()
            : null;

        if ($students) {
            $students->getCollection()->each(function (Student $student) {
                $advisor = trim((string) $student->academic_advisor);
                $student->setAttribute('advisor_code', preg_match('/\(([^()]*)\)\s*$/u', $advisor, $matches)
                    ? trim($matches[1])
                    : (preg_match('/^[A-Za-z0-9._-]+$/', $advisor) ? $advisor : '-'));

                $payments = $student->academicProfile?->bpp_periods ?? [];
                $currentPayment = $student->academicProfile
                    ? ($student->academicProfile->groups['bpp'] ?? null)
                    : ($student->bppPayment ? ['status' => $student->bppPayment->status, 'period' => null] : null);
                if (is_array($currentPayment) && ($currentPayment['status'] ?? null) !== null) {
                    $period = $currentPayment['period'] ?? '';
                    if (!array_key_exists($period, $payments)) $payments[$period] = $currentPayment;
                }
                krsort($payments, SORT_STRING);
                $latestPayment = collect($payments)->first();
                $student->setAttribute('bpp_status', is_array($latestPayment) ? ($latestPayment['status'] ?? null) : null);

                if ($student->academicProfile) {
                    $languageFacts = \App\Support\SidangTaLanguageHistory::facts(
                        $student->academicProfile->groups['language'] ?? null
                    );
                    $student->setAttribute('latest_eprt_score', $languageFacts['score']);
                    return;
                }

                $student->setAttribute('latest_eprt_score', $student->eprts->max('total_score'));
            });

            $students->getCollection()->each(function (Student $student) {
                $student->setAttribute('skpi_approved', $this->skpiApproved($student));
            });
        }

        $angkatanList = Student::select('academic_year') 
            ->distinct()
            ->orderBy('academic_year', 'desc')
            ->pluck('academic_year');

        $prodiList = Student::select('study_program')
            ->distinct()
            ->orderBy('study_program')
            ->pluck('study_program');

        return view('students.index', compact('students', 'angkatanList', 'prodiList', 'hasFilter'));
    }

    private function skpiApproved(Student $student): ?bool
    {
        if ($student->academicProfile) {
            $groups = $student->academicProfile->groups ?? [];
            if (!array_key_exists('skpi', $groups) || !is_array($groups['skpi'])) return null;
            $skpi = $groups['skpi'];
            if (is_bool($skpi['approved'] ?? null)) return $skpi['approved'];
            $status = $skpi['status'] ?? null;
        } else {
            $raw = $student->skpi?->raw_data ?? [];
            $approved = app(\App\Services\SidangTaAdmissionFacts::class)->skpiApproval($raw);
            if ($approved !== null) return $approved;
            $status = $raw['status_skpi'] ?? $raw['status'] ?? $raw['approval_status'] ?? null;
        }

        if (!is_scalar($status)) return null;

        return match (mb_strtolower(trim((string) $status))) {
            'disetujui', 'approved', 'ya', 'y', '1', 'true', 'lulus' => true,
            'tidak disetujui', 'belum disetujui', 'rejected', 'ditolak', 'tidak', 'n', '0', 'false', 'pending', 'menunggu' => false,
            default => null,
        };
    }

    public function export(Request $request)
    {
        abort_if($request->user()->hasAnyRole(['Pelaksana', 'Pengamat']), 403);

        $students = Student::query()
            ->with(['academicProfile', 'skpi', 'tak', 'courseIssues', 'sidangTingkat', 'bppPayment'])
            ->with(['eprts' => fn ($query) => $query
                ->where(fn ($rows) => $rows->whereNull('category')->orWhere('category', ''))
                ->whereNotNull('total_score')->where('total_score', '>=', 0)
                ->where(fn ($rows) => $rows->whereNull('test_date')->orWhereDate('test_date', '<=', today()))])
            ->when($request->filled('prodi'), fn ($query) => $query->where('study_program', $request->query('prodi')))
            ->when($request->filled('angkatan'), fn ($query) => $query->where('academic_year', $request->query('angkatan')))
            ->when($request->filled('search'), fn ($query) => $query->where(function ($inner) use ($request) {
                $search = $request->query('search');
                $inner->where('name', 'like', "%{$search}%")->orWhere('student_number', 'like', "%{$search}%");
            }))
            ->orderByDesc('created_at')->get();

        $studentNumbers = $students->pluck('student_number')->filter()->values();
        $phoneByNumber = [];
        if ($studentNumbers->isNotEmpty()) {
            $ssoUsers = User::query()
                ->where(fn ($query) => $query->whereIn('employee_id', $studentNumbers)->orWhereIn('username', $studentNumbers))
                ->get(['employee_id', 'username', 'phone']);
            foreach ($ssoUsers as $user) {
                if ($user->username) $phoneByNumber[$user->username] ??= $user->phone;
                if ($user->employee_id) $phoneByNumber[$user->employee_id] = $user->phone;
            }
        }

        $rows = $students->map(function (Student $student) use ($phoneByNumber) {
            $profile = $student->academicProfile;
            $payments = $profile?->bpp_periods ?? [];
            $currentPayment = $profile
                ? ($profile->groups['bpp'] ?? null)
                : ($student->bppPayment ? ['status' => $student->bppPayment->status, 'period' => null] : null);
            if (is_array($currentPayment) && ($currentPayment['status'] ?? null) !== null) {
                $period = $currentPayment['period'] ?? '';
                if (!array_key_exists($period, $payments)) $payments[$period] = $currentPayment;
            }
            krsort($payments, SORT_STRING);
            $payment = collect($payments)->first();
            $eprtScore = $profile
                ? \App\Support\SidangTaLanguageHistory::facts($profile->groups['language'] ?? null)['score']
                : $student->eprts->max('total_score');

            $row = [
                'NIM' => $student->student_number,
                'Nama Mahasiswa' => $student->name,
                'Prodi' => $student->study_program ?: '-',
                'Kode Doswal' => $this->advisorCode($student->academic_advisor),
                'Angkatan' => $student->academic_year ?? '-',
                'Status' => $student->status ?? '-',
                'SKS Lulus' => $student->total_credits ?? '-',
                'SKS Belum Lulus' => $student->courseIssues?->credits_remaining ?? '-',
                'IPK' => $student->gpa ?? '-',
                'Semester Aktif' => match ((int) $student->active_semester) {
                    1 => 'Ganjil', 2 => 'Genap', default => $student->active_semester ?? '-',
                },
                'EPRT' => $eprtScore ?? '-',
                'TAK' => $student->tak?->total_points !== null ? (int) round((float) $student->tak->total_points) : '-',
            ];
            foreach (range(1, 4) as $level) {
                $passed = $student->sidangTingkat?->{'tingkat_'.$level};
                $row['Sidang Tingkat '.$level] = $passed === null ? '-' : ($passed ? 'Ya' : 'Tidak');
            }
            $row['Status BPP'] = is_array($payment) ? ($payment['status'] ?? '-') : '-';
            $row['Status SKPI'] = match ($this->skpiApproved($student)) {
                true => 'Disetujui', false => 'Tidak disetujui', default => 'Belum Mengajukan',
            };
            $row['No.HP'] = ($phoneByNumber[$student->student_number] ?? null) ?: ($student->phone_number ?: '-');

            return $row;
        });

        return (new FastExcel($rows))->escapeFormulas()->download('data-mahasiswa-'.now()->format('Y-m-d_H-i-s').'.xlsx');
    }

    private function advisorCode(?string $advisor): string
    {
        $advisor = trim((string) $advisor);
        if (preg_match('/\(([^()]*)\)\s*$/u', $advisor, $matches)) return trim($matches[1]);
        return preg_match('/^[A-Za-z0-9._-]+$/', $advisor) ? $advisor : '-';
    }

    public function previewCookies(Request $request)
    {
        $request->validate([
            'cookie_string' => ['required', 'string', 'max:5000'],
        ]);

        $url    = config('services.master_data.mahasiswa_endpoint');
        $result = $this->masterData->fetchWithCookieString($url, $request->cookie_string);

        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message']
            ], 422);
        }

        $angkatanFromCookies = collect($result['data'])
            ->pluck('tahun_akademik')
            ->unique()
            ->sort()
            ->values();

        return response()->json([
            'success'  => true,
            'data'     => $result['data'],
            'total'    => count($result['data']),
            'angkatan' => $angkatanFromCookies,
        ]);
    }

    public function importFromCookies(Request $request)
    {
        $request->validate([
            'cookie_string' => ['required', 'string', 'max:5000'],
        ]);

        $url    = config('services.master_data.mahasiswa_endpoint');
        $result = $this->masterData->fetchWithCookieString($url, $request->cookie_string);

        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        \App\Jobs\ProcessStudentSync::dispatch($result['data']);

        $message = "Proses sinkronisasi " . count($result['data']) . " data mahasiswa sedang berjalan di latar belakang (background).";

        return redirect()->route('students.index')->with('success', $message);
    }

    /**
     * Dispatch the campus portal scraping job from the dashboard UI.
     */
    public function scrapePortal(Request $request)
    {
        $request->validate([
            'cookie_string' => ['required', 'string', 'min:10'],
            'prodi_id'      => ['nullable', 'integer'], // ID Prodi iGracias
        ]);

        $testUrl = config('igracias.endpoints.student_list');
        $testParams = [
            'act' => 'viewMasterStudent', 'sEcho' => 1, 'iColumns' => 24, 'sColumns' => '',
            'iDisplayStart' => 0, 'iDisplayLength' => 1,
            'sSearch' => '', 'bRegex' => 'false',
            'iSortCol_0' => 0, 'sSortDir_0' => 'asc', 'iSortingCols' => 1,
            'studentType' => 1, 'generation' => 1819, 'studyProgram' => $request->prodi_id ?: 113,
            'semester' => '', 'provinceid' => '', 'suku' => '', 'class1' => '', 'class2' => '', 'class3' => '',
        ];

        $pageid = config('igracias.pageid');
        $referer = 'https://igracias.telkomuniversity.ac.id/';
        if (!empty($pageid)) {
            $referer .= '?pageid=' . $pageid;
        }

        try {
            $response = \Illuminate\Support\Facades\Http::withoutVerifying()
                ->withHeaders([
                    'Cookie'           => $request->cookie_string,
                    'User-Agent'       => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
                    'X-Requested-With' => 'XMLHttpRequest',
                    'Accept'           => 'application/json, text/html',
                    'Referer'          => $referer,
                ])
                ->timeout(15)
                ->get($testUrl, $testParams);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('scrapePortal: Pre-check request failed', ['error' => $e->getMessage()]);
            return back()->with('error', 'Gagal menghubungi server iGracias. Periksa koneksi internet dan coba lagi.');
        }

        $body      = strtolower($response->body());
        $status    = $response->status();
        $isExpired = false;
        $isPermissionDenied = false;

        \Illuminate\Support\Facades\Log::info('scrapePortal: Pre-check response', [
            'http_status'  => $status,
            'body_length'  => strlen($response->body()),
            'body_preview' => substr($response->body(), 0, 500),
        ]);

        if (str_contains($body, 'you_dont_have_permission')) {
            $controlProdi = 113;
            $controlTestParams = array_merge($testParams, ['studyProgram' => $controlProdi]);
            try {
                $controlResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
                    ->withHeaders([
                        'Cookie'           => $request->cookie_string,
                        'User-Agent'       => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
                        'X-Requested-With' => 'XMLHttpRequest',
                        'Accept'           => 'application/json, text/html',
                        'Referer'          => $referer,
                    ])
                    ->timeout(15)
                    ->get($testUrl, $controlTestParams);
                
                $controlBody = strtolower($controlResponse->body());
                $controlJson = $controlResponse->json();
                
                if (str_contains($controlBody, 'you_dont_have_permission')) {
                    $isExpired = true;
                } elseif (is_array($controlJson) && (isset($controlJson['aaData']) || isset($controlJson['iTotalDisplayRecords']))) {
                    $isPermissionDenied = true;
                } else {
                    $isExpired = true;
                }
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::warning('scrapePortal: Pre-check kontrol request gagal', ['error' => $e->getMessage()]);
                $isPermissionDenied = true;
            }
        }

        if (!$isPermissionDenied) {
            if (in_array($status, [401, 403]) || ($status >= 300 && $status < 400)) {
                $isExpired = true;
            } else {
                $indicators = [
                    'id="loginform"', "id='loginform'", 'name="textpassword"', "name='textpassword'",
                    'sso username', 'session expired', 'sesi anda telah berakhir',
                    'redirect_to_login', 'APPLICATION_ID__',
                ];
                foreach ($indicators as $ind) {
                    if (str_contains($body, strtolower($ind))) {
                        $isExpired = true;
                        break;
                    }
                }
            }

            if (!$isExpired) {
                $json = $response->json();
                if (!is_array($json) || !isset($json['aaData'])) {
                    if (is_array($json) && isset($json['iTotalDisplayRecords'])) {
                        \Illuminate\Support\Facades\Log::info('scrapePortal: Pre-check valid DataTables response (empty data, but session OK)');
                    } else {
                        $isExpired = true;
                    }
                }
            }
        }

        if ($isExpired) {
            return back()->with('error',
                'Gagal: Cookie String sudah expired atau tidak valid. Silakan login ulang ke iGracias.'
            );
        }

        if (\Illuminate\Support\Facades\Cache::has('scraping-job-running')) {
            return back()->with('error',
                'Scraping job sedang berjalan! Tunggu job sebelumnya selesai sebelum menjalankan yang baru.'
            );
        }

        $prodiFilter = $request->prodi_id ? [(int) $request->prodi_id] : null;
        $startPhase  = (int) ($request->start_phase ?? 1);
        ProcessCampusScraping::dispatch($request->cookie_string, $prodiFilter, $startPhase);

        $totalStudents = Student::count();
        $belumScrape = Student::whereNull('gpa')->count();
        $message = "Scraping job dispatched! Mengambil data mahasiswa di background. "
                 . "({$belumScrape} profil mahasiswa menunggu diperbarui dari total {$totalStudents} di database). "
                 . "Pastikan queue worker berjalan (php artisan queue:work).";

        return redirect()->route('students.index')->with('success', $message);
    }

    public function create()
    {
        return view('students.create');
    }

    public function store(StoreStudentRequest $request)
    {
        Student::create($request->validated());
        return redirect()->route('students.index')
            ->with('success', 'Mahasiswa berhasil ditambahkan.');
    }

    public function edit(Student $student)
    {
        return view('students.edit', compact('student'));
    }

    public function update(UpdateStudentRequest $request, Student $student)
    {
        $data = $request->validated();

        if ($request->hasFile('profile_photo')) {
            if ($student->profile_photo) {
                Storage::disk('public')->delete($student->profile_photo);
            }
            $data['profile_photo'] = $request->file('profile_photo')
                ->store('foto-mahasiswa', 'public');
        } else {
            unset($data['profile_photo']);
        }

        $student->update($data);

        return redirect()->route('students.index')
            ->with('success', "Data {$student->name} berhasil diperbarui.");
    }

    public function destroy(Student $student)
    {
        if ($student->profile_photo) {
            Storage::disk('public')->delete($student->profile_photo);
        }
        $student->delete();
        return redirect()->route('students.index')
            ->with('success', 'Data mahasiswa berhasil dihapus.');
    }

    public function show(Student $student)
    {
        $this->authorize('view', $student);

        $activeAcademicPeriod = AcademicPeriod::current();
        $student->load([
            'courses' => fn($query) => $query->with('academicPeriod')
                ->orderByDesc('academic_year')
                ->orderByDesc('semester')
                ->orderBy('course_code'),
            'grades' => fn($query) => $query->orderByDesc('academic_year')->orderBy('course_code'),
        ]);
        $krsAktif = $activeAcademicPeriod
            ? $student->courses->where('academic_period_id', $activeAcademicPeriod->id)->values()
            : collect();
        $krsLabel = $activeAcademicPeriod?->label;
        $krsStudySemester = $krsAktif->first()?->semester;

        $student->load([
            'activities'  => fn($q) => $q->orderBy('date', 'desc'),
            // Relasi profil akademik (iGracias + BASILA)
            'finalProject',
            'tak',
            'skpi',
            'sidangTingkat',
            'basilaApproval',
            'finalProjectGrade',
            'courseIssues',
            'graduationPayment',
            'bppPayment',
        ]);

        $detail = app(\App\Services\StudentAcademicDetail::class)->forStudent($student);
        $totalTak = $detail['tak_score'];

        return view('students.show', compact(
            'student',
            'totalTak',
            'detail',
            'activeAcademicPeriod',
            'krsAktif',
            'krsLabel',
            'krsStudySemester'
        ));
    }
}
