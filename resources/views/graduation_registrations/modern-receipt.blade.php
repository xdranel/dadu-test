<x-app-layout>
    <x-slot name="header">Detail Pendaftaran Yudisium</x-slot>

    @php
        $documentLabels = \App\Support\GraduationRequirements::allDocumentLabels();
        $documentsByStage = $registration->documents->groupBy(
            fn ($document) => \App\Support\GraduationRequirements::documentStep($document->document_type)
        );
    @endphp

    <div class="mx-auto max-w-6xl space-y-5">
        @include('graduation_registrations.partials.modern-errors')

        <section class="campus-card overflow-hidden">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-rose-100 bg-rose-50/60 p-5 sm:p-6">
                <div class="min-w-0">
                    <p class="break-words text-xs font-semibold uppercase tracking-wide text-[#DA2D3B]">
                        {{ $registration->period?->name ?? $registration->graduation_period ?? 'Periode tidak tersedia' }}
                    </p>
                    <h2 class="mt-1 break-words text-xl font-bold text-slate-900">{{ $registration->student_name }}</h2>
                    <p class="mt-1 break-words text-sm text-slate-600">
                        {{ $registration->student_number }} · {{ $registration->study_program ?: 'Program studi belum tersedia' }}
                    </p>
                </div>
                <x-status-badge :status="$registration->status"
                    :label="$registration->status === 'submitted' ? 'Menunggu peninjauan' : $registration->status_label" />
            </div>
            <p class="px-5 py-3 text-xs text-slate-500 sm:px-6">
                Dikirim: {{ $registration->submitted_at?->translatedFormat('d M Y H:i') ?? 'Belum tersedia' }}
            </p>
        </section>

        @include('graduation_registrations.partials.student-review-notes')
        @include('sidang_ta_registrations.partials.detail-academic', ['graduationAcademic' => true])

        <section data-yudisium-summary class="campus-card p-5 sm:p-6">
            <h2 class="text-lg font-bold text-slate-900">Data pendaftaran</h2>
            <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach([
                    'Nomor WA Aktif Mahasiswa' => $registration->student_phone,
                    'Nomor WA Aktif Orang Tua/Wali' => $registration->parent_phone,
                    'Email pribadi' => $registration->personal_email,
                    'Predikat' => $registration->honors_predicate_label,
                    'Kriteria prestasi' => $registration->predicate_criteria_label,
                ] as $label => $value)
                    <div>
                        <dt class="text-xs text-slate-500">{{ $label }}</dt>
                        <dd class="mt-1 break-words text-sm font-semibold text-slate-800">{{ filled($value) ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section class="campus-card overflow-hidden">
            <h2 class="border-b border-slate-100 px-5 py-4 text-lg font-bold text-slate-900 sm:px-6">Dokumen yang diunggah</h2>
            <div data-final-documents class="space-y-4 px-5 pb-4 sm:px-6">
                @foreach([2 => 'Tahap 2 · Berkas persyaratan', 3 => 'Tahap 3 · Berkas predikat'] as $stage => $title)
                    @continue(!isset($documentsByStage[$stage]))
                    <section data-document-stage="{{ $stage }}" class="divide-y divide-slate-100">
                        <h3 class="border-b border-slate-100 py-3 text-sm font-bold text-slate-800">{{ $title }}</h3>
                        @foreach($documentsByStage[$stage] as $document)
                            @include('sidang_ta_registrations.partials.submitted-document-row', [
                                'documentLabel' => $documentLabels[$document->document_type] ?? $document->document_type,
                                'documentRoutePrefix' => 'graduation-registration-documents',
                            ])
                        @endforeach
                    </section>
                @endforeach
                @if($registration->documents->isEmpty())
                    <p class="pt-4 text-sm text-slate-500">Belum ada dokumen tersimpan.</p>
                @endif
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('graduation-registrations.index') }}" class="btn btn-secondary">Kembali</a>
            @if($canRevise)
                <a data-revise-registration href="{{ route('graduation-registrations.edit', $registration) }}" class="btn btn-primary">Perbaiki Pengajuan</a>
            @endif
        </div>
    </div>
    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
