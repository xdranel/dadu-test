<x-app-layout>
    <x-slot name="header">Detail Pendaftaran Yudisium</x-slot>

    @php
        $events = $registration->logs->map(fn ($log) => [
            'action' => $log->action === 'revision_requested' ? 'needs_review' : $log->action,
            'label' => $log->action_label,
            'time' => ($log->performed_at ?? $log->created_at)?->translatedFormat('d M Y, H:i') . ' WIB',
            'actor' => $log->performer?->name,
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
        <header class="campus-card overflow-hidden">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-rose-100 bg-rose-50/60 p-5 sm:p-6">
                <div class="min-w-0">
                    <h2 class="break-words text-xl font-bold text-slate-900">{{ $registration->student_name }}</h2>
                    <p class="mt-1 break-words text-sm text-slate-600">{{ $registration->student_number }} · {{ $registration->study_program ?: 'Program studi belum tersedia' }}</p>
                    <p class="mt-2 break-words text-xs font-semibold uppercase tracking-wide text-[#DA2D3B]">{{ $registration->graduation_period ?? 'Periode tidak tersedia' }}</p>
                </div>
                <x-status-badge :status="$registration->status" :label="$registration->status_label" />
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 sm:px-6">
                <p class="text-xs text-slate-500">Dibuat: {{ $registration->created_at->translatedFormat('d F Y, H:i') }} WIB</p>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('graduation-registrations.index') }}" class="btn btn-secondary">Kembali</a>
                    @if($registration->isEditable())
                        <a href="{{ route('graduation-registrations.edit', $registration) }}" class="btn btn-primary">
                            {{ $registration->status === 'needs_review' ? 'Perbaiki Pengajuan' : 'Edit Pendaftaran' }}
                        </a>
                    @endif
                </div>
            </div>
        </header>

        <!-- Review Notes -->
        @if($registration->review_notes && in_array($registration->status, ['needs_review', 'rejected', 'approved']))
        <div class="mb-5 p-4 rounded-2xl border {{ $registration->status === 'approved' ? 'bg-emerald-50 border-emerald-200' : 'bg-amber-50 border-amber-200' }}">
            <p class="text-sm font-bold {{ $registration->status === 'approved' ? 'text-emerald-800' : 'text-amber-800' }} mb-1">
                Catatan Reviewer
            </p>
            <p class="text-xs sm:text-sm {{ $registration->status === 'approved' ? 'text-emerald-700' : 'text-amber-700' }} leading-relaxed">{{ $registration->review_notes }}</p>
        </div>
        @endif

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12">
            <!-- Main Content -->
            <div class="min-w-0 space-y-5 lg:col-span-7">
                <!-- 1. Data Mahasiswa -->
                <section class="campus-card space-y-4 p-5 sm:p-6">
                    <h3 class="text-lg font-bold text-slate-900">Info Pengajuan</h3>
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
                    <h3 class="border-b border-slate-100 px-5 py-4 text-lg font-bold text-slate-900 sm:px-6">Dokumen Pendukung</h3>
                    <div class="divide-y divide-slate-100 px-5 sm:px-6">
                        @foreach($documentTypes as $type => $label)
                            @php $doc = $registration->getDocumentByType($type); @endphp
                            <article class="flex flex-wrap items-start justify-between gap-3 py-4">
                                <div class="min-w-0 flex-1 basis-44">
                                    <h4 class="text-base font-bold text-slate-900">{{ $label }}</h4>
                                    @if($doc)
                                        <p class="mt-1 break-words text-xs text-slate-500">{{ $doc->file_name }} · {{ $doc->file_size_human }}</p>
                                        @if($doc->notes && $doc->status === 'rejected')
                                            <p class="mt-2 whitespace-pre-line break-words text-xs text-rose-800">{{ $doc->notes }}</p>
                                        @endif
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    @if($doc)
                                        <span class="badge {{ $doc->status_badge }}">{{ $doc->status_label }}</span>
                                        <button type="button" class="btn btn-secondary" aria-haspopup="dialog"
                                                data-preview-url="{{ route('graduation-registration-documents.preview', $doc) }}"
                                                data-download-url="{{ route('graduation-registration-documents.download', $doc) }}"
                                                data-file-name="{{ $doc->file_name }}"
                                                data-is-pdf="{{ strtolower($doc->file_type) === 'pdf' ? 'true' : 'false' }}"
                                                @click="openPreviewModal($el.dataset.previewUrl, $el.dataset.downloadUrl, $el.dataset.fileName, $el.dataset.isPdf === 'true')">
                                            Lihat berkas
                                        </button>
                                        <a href="{{ route('graduation-registration-documents.download', $doc) }}" class="btn btn-secondary">
                                            Unduh
                                        </a>
                                    @else
                                        <span class="badge badge-slate">Belum diunggah</span>
                                    @endif
                                </div>
                            </article>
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
                            $predicatePreviewUrl = asset('storage/' . $registration->predicate_document_path);
                        @endphp
                        <div class="detail-row">
                            <span class="detail-label">Dokumen Persyaratan Predikat</span>
                            <span class="detail-value break-words flex items-center gap-2">
                                <button type="button"
                                        @click="openPreviewModal('{{ $predicatePreviewUrl }}', '{{ $predicatePreviewUrl }}', '{{ addslashes($registration->predicate_document_name) }}', {{ $isPredicatePdf ? 'true' : 'false' }})"
                                        class="text-xs text-sky-700 font-semibold hover:underline flex items-center gap-1 cursor-pointer">
                                    <svg class="w-4 h-4 text-sky-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                    </svg>
                                    {{ $registration->predicate_document_name }}
                                </button>
                                <a href="{{ $predicatePreviewUrl }}"
                                   onclick="event.preventDefault();fetch(this.href).then(r=>r.blob()).then(b=>{const a=document.createElement('a');a.href=URL.createObjectURL(b);a.download='{{ addslashes($registration->predicate_document_name) }}';a.click();URL.revokeObjectURL(a.href);})"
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
</x-app-layout>
