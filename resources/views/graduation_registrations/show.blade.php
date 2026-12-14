<x-app-layout>
    <x-slot name="header">Detail Pendaftaran Yudisium</x-slot>

    @php
        $events = $registration->logs->map(fn ($log) => [
            'action' => $log->action === 'revision_requested' ? 'needs_review' : $log->action,
            'label' => $log->action_label,
            'time' => ($log->performed_at ?? $log->created_at)?->translatedFormat('d M Y, H:i') . ' WIB',
            'actor' => \App\Support\ReviewHistoryActor::publicName($log->action, $log->performed_by !== null),
            'notes' => $log->notes,
        ]);
    @endphp

    <div class="mx-auto max-w-6xl space-y-5" x-data="{
        openPreview: false,
        previewUrl: '',
        downloadUrl: '',
        previewName: '',
        isPdf: false,
        openPreviewModal(url, downloadUrl, fileName, isPdf) {
            this.previewUrl = url;
            this.downloadUrl = downloadUrl;
            this.previewName = fileName;
            this.isPdf = isPdf;
            this.openPreview = true;
            this.$refs.previewDialog.showModal();
        }
    }">
        <section class="campus-card overflow-hidden">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-rose-100 bg-rose-50/60 p-5 sm:p-6">
                <div class="min-w-0">
                    <p class="break-words text-xs font-semibold uppercase tracking-wide text-[#DA2D3B]">{{ $registration->graduation_period ?? 'Periode tidak tersedia' }}</p>
                    <h2 class="mt-1 break-words text-xl font-bold text-slate-900">{{ $registration->student_name }}</h2>
                    <p class="mt-1 break-words text-sm text-slate-600">{{ $registration->student_number }} · {{ $registration->study_program ?: 'Program studi belum tersedia' }}</p>
                </div>
                <x-status-badge :status="$registration->status" :label="$registration->status === 'submitted' ? 'Menunggu peninjauan' : $registration->status_label" />
            </div>
            <p class="px-5 py-3 text-xs text-slate-500 sm:px-6">
                Dikirim: {{ $registration->submitted_at?->translatedFormat('d M Y H:i') ?? 'Belum tersedia' }}
            </p>
        </section>

        @include('graduation_registrations.partials.student-review-notes')
        @include('sidang_ta_registrations.partials.detail-academic', ['graduationAcademic' => true])

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12">
            <!-- Main Content -->
            <div class="min-w-0 space-y-5 lg:col-span-7">
                <!-- 1. Data Mahasiswa -->
                <section class="campus-card space-y-4 p-5 sm:p-6">
                    <h3 class="text-lg font-bold text-slate-900">Data pendaftaran</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <section class="min-w-0 rounded-xl border border-slate-200 p-4">
                            <h4 class="mb-3 font-bold text-slate-800">Data Mahasiswa</h4>
                            <dl class="space-y-3 text-sm">
                                @foreach([
                                    'Nama Mahasiswa' => $registration->student_name,
                                    'NIM' => $registration->student_number,
                                    'Program Studi' => $registration->study_program,
                                    'Email Pribadi' => $registration->personal_email,
                                    'No. HP Mahasiswa' => $registration->student_phone,
                                    'No. HP Orang Tua' => $registration->parent_phone,
                                ] as $label => $value)
                                    <div>
                                        <dt class="text-xs text-slate-500">{{ $label }}</dt>
                                        <dd class="mt-1 break-words font-medium text-slate-800">{{ $value ?? '—' }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </section>
                        <section class="min-w-0 rounded-xl border border-slate-200 p-4">
                            <h4 class="mb-3 font-bold text-slate-800">Ringkasan Yudisium</h4>
                            <dl class="space-y-3 text-sm">
                                <div>
                                    <dt class="text-xs text-slate-500">Periode Yudisium</dt>
                                    <dd class="mt-1 break-words font-medium text-slate-800">{{ $registration->graduation_period ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500">Tanggal Selesai Revisi</dt>
                                    <dd class="mt-1 font-medium text-slate-800">{{ $registration->revision_completion_date?->translatedFormat('d F Y') ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500">Pengajuan Predikat</dt>
                                    <dd class="mt-1 font-medium text-slate-800">{{ $registration->honors_predicate_label }}</dd>
                                </div>
                            </dl>
                        </section>
                    </div>
                </section>

                <!-- 2. Perubahan Judul Pasca Sidang -->
                <div class="campus-card">
                    <div class="px-5 py-3.5 border-b border-slate-100">
                        <h3 class="text-base font-bold text-slate-900">Perubahan Judul Pasca Sidang</h3>
                    </div>
                    <div class="px-5 py-4 space-y-1">
                        <div class="detail-row">
                            <span class="detail-label">Perubahan Judul</span>
                            <span class="detail-value break-words font-semibold {{ $registration->has_title_change ? 'text-amber-700' : 'text-slate-700' }}">
                                {{ $registration->has_title_change ? 'Ya' : 'Tidak' }}
                            </span>
                        </div>
                        @if($registration->has_title_change)
                        <div class="detail-row">
                            <span class="detail-label">Status SK TA</span>
                            <span class="detail-value break-words">
                                @if($registration->sk_update_status === 'processed_laa')
                                    Sudah Mengajukan dan Sudah Diproses LAA
                                @elseif($registration->sk_update_status === 'not_processed_laa')
                                    Sudah Mengajukan, Belum Diproses LAA
                                @else
                                    -
                                @endif
                            </span>
                        </div>
                        @if($registration->sk_update_submission_date)
                        <div class="detail-row">
                            <span class="detail-label">Tanggal Submit SK TA</span>
                            <span class="detail-value break-words">{{ $registration->sk_update_submission_date->translatedFormat('d F Y') }}</span>
                        </div>
                        @endif
                        @endif
                    </div>
                </div>

                <section class="campus-card overflow-hidden">
                    <h3 class="border-b border-slate-100 px-5 py-4 text-lg font-bold text-slate-900 sm:px-6">Dokumen yang diunggah</h3>
                    <div class="divide-y divide-slate-100 px-5 sm:px-6">
                        @foreach($documentTypes as $type => $label)
                            @php
                                $document = $registration->getDocumentByType($type);
                            @endphp
                            @if($document)
                                @include('sidang_ta_registrations.partials.submitted-document-row', [
                                    'documentLabel' => $label,
                                    'documentRoutePrefix' => 'graduation-registration-documents',
                                ])
                            @else
                                <div class="flex flex-wrap items-center justify-between gap-3 py-4">
                                    <p class="text-sm font-semibold text-slate-800">{{ $label }}</p>
                                    <span class="text-xs text-slate-600">Belum diunggah</span>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </section>

                <!-- 7. Predikat Kelulusan (CUMLAUDE / SUMMA CUMLAUDE) -->
                <div class="campus-card">
                    <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                        <h3 class="text-base font-bold text-slate-900">Predikat Kelulusan</h3>
                        <span class="badge {{ $registration->honors_predicate && $registration->honors_predicate !== 'none' ? 'badge-success' : 'badge-slate' }}">
                            {{ $registration->honors_predicate_label }}
                        </span>
                    </div>
                    <div class="px-5 py-4 space-y-1">
                        <div class="detail-row">
                            <span class="detail-label">Pengajuan Predikat</span>
                            <span class="detail-value break-words font-semibold text-slate-800">{{ $registration->honors_predicate_label }}</span>
                        </div>
                        @if($registration->honors_predicate && $registration->honors_predicate !== 'none')
                        <div class="detail-row">
                            <span class="detail-label">Kriteria Tambahan</span>
                            <span class="detail-value break-words font-semibold text-sky-700">{{ $registration->predicate_criteria_label }}</span>
                        </div>
                        @if($registration->predicate_criteria === 'hki')
                        <div class="detail-row">
                            <span class="detail-label">Nama Mitra UMKM</span>
                            <span class="detail-value break-words">{{ $registration->predicate_umkm_partner ?? '-' }}</span>
                        </div>
                        @elseif($registration->predicate_criteria === 'lomba')
                        <div class="detail-row">
                            <span class="detail-label">Capaian Tingkat Lomba</span>
                            <span class="detail-value break-words font-medium">{{ $registration->predicate_competition_level_label }}</span>
                        </div>
                        @elseif($registration->predicate_criteria === 'publikasi')
                        <div class="detail-row">
                            <span class="detail-label">Indeks Jurnal</span>
                            <span class="detail-value break-words font-medium">{{ $registration->predicate_journal_index_label }}</span>
                        </div>
                        @endif

                        @if($registration->predicate_document_path)
                        @php
                            $isPredicatePdf = strtolower(pathinfo($registration->predicate_document_name, PATHINFO_EXTENSION)) === 'pdf';
                            $predicatePreviewUrl = route('graduation-predicate-document.preview', $registration);
                            $predicateDownloadUrl = route('graduation-predicate-document.download', $registration);
                        @endphp
                        <div class="detail-row">
                            <span class="detail-label">Dokumen Persyaratan Predikat</span>
                            <span class="detail-value break-words flex items-center gap-2">
                                <button type="button"
                                        data-preview-url="{{ $predicatePreviewUrl }}" data-download-url="{{ $predicateDownloadUrl }}"
                                        data-file-name="{{ $registration->predicate_document_name }}" data-is-pdf="{{ $isPredicatePdf ? 'true' : 'false' }}"
                                        @click="openPreviewModal($el.dataset.previewUrl, $el.dataset.downloadUrl, $el.dataset.fileName, $el.dataset.isPdf === 'true')"
                                        class="text-xs text-sky-700 font-semibold hover:underline flex items-center gap-1 cursor-pointer">
                                    <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    </svg>
                                    {{ $registration->predicate_document_name }}
                                </button>
                                <a href="{{ $predicateDownloadUrl }}"
                                   class="text-slate-400 hover:text-slate-700 p-1" title="Unduh File">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                    </svg>
                                </a>
                            </span>
                        </div>
                        @endif
                        @endif
                    </div>
                </div>

                <!-- 8. Catatan Tambahan -->
                <div class="campus-card">
                    <div class="px-5 py-3.5 border-b border-slate-100">
                        <h3 class="text-base font-bold text-slate-900">Catatan Tambahan</h3>
                    </div>
                    <div class="px-5 py-4">
                        <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">
                            {{ $registration->biodata_correction_note ?: 'Tidak ada catatan koreksi biodata.' }}
                        </p>
                    </div>
                </div>
            </div>

            <aside class="min-w-0 space-y-5 lg:col-span-5">
                <x-graduation.campus-data-display :campusData="$campusData ?? []" />

                <section class="campus-card space-y-4 p-5 sm:p-6">
                    <h3 class="text-lg font-bold text-slate-900">Riwayat Status</h3>
                    <x-sidang-ta.status-timeline :events="$events" />
                </section>
            </aside>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('graduation-registrations.index') }}" class="btn btn-secondary">Kembali</a>
            @if($canRevise)
                <a data-revise-registration href="{{ route('graduation-registrations.edit', $registration) }}" class="btn btn-primary">
                    {{ $registration->status === 'needs_review' ? 'Perbaiki Pengajuan' : 'Edit Pendaftaran' }}
                </a>
            @endif
        </div>

        <dialog x-ref="previewDialog" @close="openPreview = false" @click.self="$el.close()"
                aria-labelledby="legacy-yudisium-preview-title"
                class="m-auto max-h-[95vh] w-11/12 max-w-5xl overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-xl backdrop:bg-slate-900/50 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                <h2 id="legacy-yudisium-preview-title" class="min-w-0 max-w-full break-words text-base font-bold text-slate-900" x-text="previewName">Pratinjau dokumen</h2>
                <div class="flex flex-wrap items-center gap-2">
                    <a :href="downloadUrl" class="btn btn-secondary">Unduh</a>
                    <a :href="previewUrl" target="_blank" rel="noopener" class="btn btn-secondary">Buka di tab baru</a>
                    <button type="button" autofocus @click="$refs.previewDialog.close()" class="btn btn-primary">Tutup</button>
                </div>
            </div>

            <div class="mt-4 min-h-40 rounded-xl bg-slate-50 p-2">
                <template x-if="openPreview && isPdf">
                    <iframe :src="previewUrl" title="Pratinjau dokumen PDF" class="h-[65vh] w-full rounded-lg border border-slate-200 bg-white"></iframe>
                </template>
                <template x-if="openPreview && !isPdf">
                    <img :src="previewUrl" :alt="previewName" class="mx-auto max-h-[65vh] max-w-full rounded-lg object-contain">
                </template>
            </div>
        </dialog>
    </div>
    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
