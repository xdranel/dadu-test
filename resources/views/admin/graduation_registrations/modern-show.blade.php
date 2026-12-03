<x-app-layout>
    <x-slot name="header">Peninjauan Pendaftaran Yudisium</x-slot>

    @php
        $requirements = \App\Support\GraduationRequirements::class;
        $reviewable = $canReview && $registration->status === 'submitted';
        $expanded = $admission['expanded_requirements'] ?? false;
        $current = $admission['current_requirements'] ?? false;
        $plagiarismFields = ['book_plagiarism_percent', 'article_plagiarism_percent'];
        $statusLabels = \App\Services\GraduationReviewQuery::STATUSES;
        $availableDocuments = $registration->documents->keyBy('document_type');
        $documentLabels = $documentTypes + array_intersect_key($requirements::allDocumentLabels(), $availableDocuments->all());
    @endphp

    <div x-data class="mx-auto max-w-6xl space-y-5">
        @if($registration->period)
            @include('graduation_registrations.partials.modern-schedule', ['schedulePeriod' => $registration->period])
        @endif
        <section class="campus-card overflow-hidden">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-rose-100 bg-rose-50/60 p-5 sm:p-6">
                <div class="min-w-0">
                    <h2 class="break-words text-xl font-bold text-slate-900">{{ $registration->student_name }}</h2>
                    <p class="mt-1 break-words text-sm text-slate-600">
                        {{ $registration->student_number }} · {{ $registration->study_program ?: 'Program studi belum tersedia' }}
                    </p>
                </div>
                <x-status-badge :status="$registration->status" :label="$statusLabels[$registration->status] ?? $registration->status_label" />
            </header>
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 sm:px-6">
                <p class="text-xs text-slate-500">
                    Dikirim: {{ $registration->submitted_at ? $registration->submitted_at->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : 'Belum tersedia' }}
                </p>
                <a href="{{ route('admin.graduation-registrations.index') }}" class="btn btn-secondary">Kembali ke Review Yudisium</a>
            </div>
        </section>

        @include('graduation_registrations.partials.modern-errors')
        @if(filled($registration->review_notes))
            <section class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                <h2 class="text-sm font-bold text-amber-900">Catatan petugas</h2>
                <p class="mt-1 whitespace-pre-line break-words text-sm text-amber-800">{{ $registration->review_notes }}</p>
            </section>
        @endif
        @if($registration->status === 'needs_review')
            <p role="status" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                Pengajuan sedang menunggu revisi mahasiswa. Berkas dapat dilihat. Peninjauan dibuka kembali setelah revisi dikirim.
            </p>
        @endif

        <section class="campus-card space-y-4 p-5">
            <header>
                <p class="text-xs font-semibold text-slate-500">Tahap 1</p>
                <h2 class="mt-1 font-bold text-slate-800">Data Dasar</h2>
            </header>
            @include('admin.graduation_registrations.partials.stage-values', ['stage' => 1])
        </section>
        <section aria-labelledby="yudisium-documents-title" class="space-y-4">
            <h2 id="yudisium-documents-title" class="text-lg font-bold text-slate-800">Dokumen yang diunggah</h2>
            @foreach([2 => 'Kelengkapan Dokumen', 3 => 'Predikat Kelulusan'] as $stage => $heading)
                <section data-yudisium-document-group="{{ $stage }}" class="campus-card space-y-4 p-5">
                    <header>
                        <p class="text-xs font-semibold text-slate-500">Tahap {{ $stage }}</p>
                        <h3 class="mt-1 font-bold text-slate-800">{{ $heading }}</h3>
                    </header>
                    @include('admin.graduation_registrations.partials.stage-values')
                    @if($stage === 2)
                        @include('graduation_registrations.partials.eprt-evidence', [
                            'history' => $admission['language']['history'] ?? [],
                            'taWaiver' => $admission['ta_waiver'] ?? null,
                        ])
                        @include('graduation_registrations.partials.ta-biodata')
                        @include('admin.graduation_registrations.partials.plagiarism')
                    @elseif($reviewable)
                        @include('admin.graduation_registrations.partials.predicate-form')
                    @endif
                    @php($stageDocuments = array_filter($documentLabels, fn ($type) => $requirements::documentStep($type) === $stage, ARRAY_FILTER_USE_KEY))
                    @if($stageDocuments)
                        <div class="grid items-start gap-4 lg:grid-cols-2">
                            @foreach($stageDocuments as $type => $label)
                                @include('admin.graduation_registrations.partials.review-document', [
                                    'document' => $availableDocuments->get($type),
                                    'requiredDocument' => isset($documentTypes[$type]),
                                ])
                            @endforeach
                        </div>
                    @elseif($stage === 3)
                        <p class="text-sm text-slate-500">Belum ada dokumen predikat kelulusan.</p>
                    @endif
                </section>
            @endforeach
        </section>

        @include('admin.graduation_registrations.partials.decision')
    </div>
    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
