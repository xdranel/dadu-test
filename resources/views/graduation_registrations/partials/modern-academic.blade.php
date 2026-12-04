@php
    $snapshot = $admission['snapshot'] ?? [];
    $display = static fn ($value) => is_scalar($value) && !in_array(trim((string) $value), ['', '-', '—'], true) ? (string) $value : 'Belum tersedia';
    $checks = $admission['checks'] ?? [];
    if (isset($admission['ta2_krs'])) {
        $checks['ta2_krs'] = $admission['ta2_krs'];
    }
    $tones = ['passed' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
        'failed' => 'border-rose-200 bg-rose-50 text-rose-900',
        'unknown' => 'border-slate-200 bg-slate-100 text-slate-700',
        'waiver' => 'border-amber-200 bg-amber-50 text-amber-900'];
@endphp

<aside data-academic-panel class="min-w-0 space-y-4" aria-label="Informasi akademik mahasiswa">
    @unless($hideIdentity ?? false)
        <section class="campus-card space-y-4 p-5">
            <h2 class="border-b border-slate-100 pb-3 text-base font-bold text-slate-800">Data mahasiswa</h2>
            <p class="break-words text-base font-semibold text-slate-900">{{ $display($student->name) }}</p>
            <dl class="grid grid-cols-2 gap-4 text-sm">
                @foreach([
                    'NIM' => $student->student_number,
                    'Program studi' => $student->study_program,
                    'Semester aktif' => $student->active_semester,
                    'Email kampus' => $student->email,
                    'Dosen wali' => $snapshot['academic_advisor'] ?? null,
                ] as $label => $value)
                    <div class="min-w-0">
                        <dt class="text-xs text-slate-500">{{ $label }}</dt>
                        <dd class="mt-1 break-words font-medium text-slate-800">{{ $display($value) }}</dd>
                    </div>
                @endforeach
            </dl>
            @if(filled($snapshot['academic_source_updated_at'] ?? null))
                <p class="text-xs text-slate-500">Sumber data diperbarui {{ $snapshot['academic_source_updated_at'] }}</p>
            @endif
        </section>
    @endunless

    <section class="campus-card space-y-4 p-5">
        <h2 class="border-b border-slate-100 pb-3 text-base font-bold text-slate-800">Detail Tugas Akhir</h2>
        <dl class="space-y-3">
            @foreach([
                'Judul TA' => 'thesis_title_id',
                'Pembimbing 1' => 'advisor_1',
                'Pembimbing 2' => 'advisor_2',
                'Penguji 1' => 'examiner_1',
                'Penguji 2' => 'examiner_2',
                'Tanggal sidang' => 'exam_date',
                'Nilai TA' => 'thesis_grade',
            ] as $label => $key)
                <div>
                    <dt class="text-xs font-semibold text-slate-500">{{ $label }}</dt>
                    <dd class="mt-1 break-words text-sm text-slate-800">{{ $display($snapshot[$key] ?? null) }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="campus-card space-y-4 p-5">
        <h2 class="text-base font-bold text-slate-900">Pemeriksaan persyaratan Yudisium</h2>
        <dl class="grid gap-3 sm:grid-cols-2">
            @foreach($checks as $key => $check)
                @php
                    $known = filled($check['value'] ?? null) && $check['value'] !== 'Belum tersedia';
                    $waiver = $key === 'eprt' && ($admission['eprt']['mode'] ?? null) === 'waiver';
                    $state = match (true) {
                        $waiver && !($admission['ta_waiver']['reusable'] ?? false) => 'waiver',
                        $check['passed'] => 'passed',
                        $known => 'failed',
                        default => 'unknown',
                    };
                    $status = match ($state) {
                        'waiver' => 'Perlu surat pemakluman',
                        'passed' => $waiver ? 'Surat pemakluman terverifikasi' : 'Memenuhi',
                        'failed' => 'Belum memenuhi',
                        default => 'Data belum tersedia',
                    };
                @endphp
                <div data-admission-gate="{{ $key }}" data-gate-state="{{ $state }}" class="min-w-0 rounded-xl border p-3 {{ $tones[$state] }}">
                    <dt class="text-sm font-semibold">{{ $check['label'] }}</dt>
                    @if($known)
                        <dd class="mt-1 break-words text-base font-bold">{{ $check['value'] }}</dd>
                    @endif
                    <dd class="mt-1 text-xs">{{ $status }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    @foreach(['retaken_courses' => 'Mata kuliah mengulang', 'failed_courses' => 'Mata kuliah belum lulus'] as $key => $label)
        @php
            $courses = $admission['facts'][$key] ?? null;
            $items = collect($courses)->flatMap(function ($course) {
                if (is_string($course)) {
                    $decoded = json_decode($course, true);
                    if (is_array($decoded)) {
                        return array_is_list($decoded) ? $decoded : [$decoded];
                    }
                    return preg_split('/\R/u', $course) ?: [$course];
                }
                return [$course];
            })->map(function ($course) {
                return is_array($course)
                    ? implode(' · ', array_filter($course, 'is_scalar'))
                    : (is_scalar($course) ? trim((string) $course) : '');
            })->reject(fn ($course) => in_array($course, ['', '-', '—'], true));
        @endphp
        <details class="campus-card p-5">
            <summary class="cursor-pointer text-sm font-bold text-slate-800">{{ $label }}</summary>
            @if($items->isEmpty())
                <p class="mt-3 text-sm text-slate-600">{{ $courses === null ? 'Data belum tersedia' : 'Tidak ada' }}</p>
            @else
                <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-slate-600">
                    @foreach($items as $course)
                        <li class="break-words">{{ $course }}</li>
                    @endforeach
                </ul>
            @endif
        </details>
    @endforeach
</aside>
