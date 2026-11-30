@php($snapshot=$admission['snapshot'] ?? [])
<aside class="space-y-4 xl:sticky xl:top-5">
    <section class="campus-card p-5"><h2 class="font-bold">Data mahasiswa &amp; Tugas Akhir</h2>
        <dl class="mt-4 space-y-3 text-sm">
        @foreach(['Nama'=>$student->name,'NIM'=>$student->student_number,'Program studi'=>$student->study_program,'Semester'=>$student->active_semester,'Email'=>$student->email,
            'Dosen wali'=>$snapshot['academic_advisor'] ?? null,'Judul TA'=>$snapshot['thesis_title_id'] ?? null,'Judul TA (Inggris)'=>$snapshot['thesis_title_en'] ?? null,
            'Pembimbing 1'=>$snapshot['advisor_1'] ?? null,'Pembimbing 2'=>$snapshot['advisor_2'] ?? null,
            'Penguji 1'=>$snapshot['examiner_1'] ?? null,'Penguji 2'=>$snapshot['examiner_2'] ?? null,'Tanggal sidang'=>$snapshot['exam_date'] ?? null,'Nilai TA'=>$snapshot['thesis_grade'] ?? null] as $label=>$value)
        <div><dt class="text-slate-500">{{ $label }}</dt><dd class="break-words font-medium">{{ $value ?? '-' }}</dd></div>
        @endforeach</dl>
    </section>
    <section class="campus-card p-4"><h2 class="mb-3 font-bold">Pemeriksaan persyaratan Yudisium</h2><div class="space-y-2">
        @foreach($admission['checks'] ?? [] as $check)<div class="rounded-lg border p-3 {{ $check['passed'] ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-rose-200 bg-rose-50 text-rose-800' }}"><h3 class="text-sm font-bold">{{ $check['label'] }}</h3><p class="mt-1 text-sm">{{ $check['value'] ?? 'Belum tersedia' }}</p></div>@endforeach
    </div></section>
    @foreach(['retaken_courses'=>'Mata kuliah mengulang','failed_courses'=>'Mata kuliah belum lulus'] as $key=>$label)
        <details class="campus-card p-4"><summary class="cursor-pointer text-sm font-bold">{{ $label }}</summary><ul class="mt-3 space-y-1 text-sm">@forelse($admission['facts'][$key] ?? [] as $course)<li>{{ is_array($course) ? implode(' · ',array_filter($course,'is_scalar')) : $course }}</li>@empty<li>{{ ($admission['facts'][$key] ?? null) === null ? 'Data belum tersedia' : 'Tidak ada' }}</li>@endforelse</ul></details>
    @endforeach
</aside>
