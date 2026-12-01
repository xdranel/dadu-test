<section data-yudisium-summary class="campus-card space-y-4 p-4 sm:p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-lg font-bold text-slate-900">{{ $heading ?? 'Info Pengajuan' }}</h2>
            <p class="mt-1 break-words text-sm text-slate-600">{{ $registration->student_name }} · {{ $registration->student_number }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="badge {{ $registration->status_badge }}">{{ $registration->status_label }}</span>
            @isset($revisionUrl)
                <a class="btn btn-primary" href="{{ $revisionUrl }}"><x-action-icon /> Detail revisi</a>
            @endisset
            <a class="btn btn-secondary" href="{{ $backUrl }}">{{ $backLabel }}</a>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 p-4">
            <h3 class="mb-4 font-bold text-slate-800">Data Mahasiswa</h3>
            <dl class="space-y-3 text-sm">
                @foreach(['Nama' => $registration->student_name, 'NIM' => $registration->student_number, 'Program studi' => $registration->study_program] as $label => $value)
                    <div class="grid gap-1 sm:grid-cols-2">
                        <dt class="text-slate-500">{{ $label }}</dt>
                        <dd class="break-words font-medium text-slate-800">{{ filled($value) ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
        <section class="rounded-xl border border-slate-200 p-4">
            <h3 class="mb-4 font-bold text-slate-800">{{ $summaryTitle ?? 'Ringkasan Yudisium' }}</h3>
            <dl class="space-y-3 text-sm">
                @foreach(['Periode' => $registration->period?->name ?? $registration->graduation_period, 'Dikirim' => $registration->submitted_at?->format('d/m/Y H:i'), 'Predikat' => $registration->honors_predicate_label, 'Kriteria prestasi' => $registration->predicate_criteria_label] as $label => $value)
                    <div class="grid gap-1 sm:grid-cols-2">
                        <dt class="text-slate-500">{{ $label }}</dt>
                        <dd class="break-words font-medium text-slate-800">{{ filled($value) ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>
</section>
