@php
    $snapshot = $admission['snapshot'] ?? [];
@endphp

<aside class="min-w-0 space-y-4">
    <section class="campus-card p-5">
        <h2 class="font-bold text-slate-800">Data Mahasiswa &amp; Tugas Akhir</h2>
        <dl class="mt-4 divide-y divide-slate-100 text-sm">
            @foreach([
                'Nama' => $student->name,
                'NIM' => $student->student_number,
                'Program studi' => $student->study_program,
                'Semester' => $student->active_semester,
                'Email' => $student->email,
                'Dosen wali' => $snapshot['academic_advisor'] ?? null,
                'Judul TA' => $snapshot['thesis_title_id'] ?? null,
                'Judul TA (Inggris)' => $snapshot['thesis_title_en'] ?? null,
                'Pembimbing 1' => $snapshot['advisor_1'] ?? null,
                'Pembimbing 2' => $snapshot['advisor_2'] ?? null,
                'Penguji 1' => $snapshot['examiner_1'] ?? null,
                'Penguji 2' => $snapshot['examiner_2'] ?? null,
                'Tanggal sidang' => $snapshot['exam_date'] ?? null,
                'Nilai TA' => $snapshot['thesis_grade'] ?? null,
            ] as $label => $value)
                <div class="grid grid-cols-2 gap-2 py-2">
                    <dt class="text-slate-500">{{ $label }}</dt>
                    <dd class="break-words font-medium text-slate-800">{{ $value ?? '—' }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="campus-card p-5">
        <h2 class="mb-4 font-bold text-slate-800">Persyaratan Yudisium</h2>
        <ul class="space-y-2">
            @foreach($admission['checks'] ?? [] as $key => $check)
                @php
                    [$status, $tone] = match (true) {
                        $key === 'eprt' && ($admission['eprt']['mode'] ?? null) === 'waiver'
                            => ['Perlu surat pemakluman', 'border-amber-200 bg-amber-50 text-amber-900'],
                        $check['passed'] => ['Terpenuhi', 'border-emerald-200 bg-emerald-50 text-emerald-900'],
                        $check['value'] === 'Belum tersedia' => ['Data belum tersedia', 'border-slate-200 bg-slate-50 text-slate-700'],
                        default => ['Belum terpenuhi', 'border-rose-200 bg-rose-50 text-rose-900'],
                    };
                @endphp
                <li class="rounded-xl border p-3 text-sm {{ $tone }}">
                    <h3 class="font-semibold">{{ $check['label'] }}</h3>
                    <p class="mt-1 text-xs">
                        {{ $status }}@if($check['value'] !== 'Belum tersedia') · {{ $check['value'] }}@endif
                    </p>
                </li>
            @endforeach
        </ul>
    </section>

    @foreach(['retaken_courses' => 'Mata kuliah mengulang', 'failed_courses' => 'Mata kuliah belum lulus'] as $key => $label)
        <details class="campus-card p-5">
            <summary class="cursor-pointer text-sm font-bold text-slate-800">{{ $label }}</summary>
            <ul class="mt-3 space-y-1 text-sm text-slate-600">
                @forelse($admission['facts'][$key] ?? [] as $course)
                    <li class="break-words">{{ is_array($course) ? implode(' · ', array_filter($course, 'is_scalar')) : $course }}</li>
                @empty
                    <li>{{ ($admission['facts'][$key] ?? null) === null ? 'Data belum tersedia' : 'Tidak ada' }}</li>
                @endforelse
            </ul>
        </details>
    @endforeach
</aside>
