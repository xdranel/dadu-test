<x-app-layout>
    <x-slot name="header">Peninjauan Pendaftaran Yudisium</x-slot>

    @php
        $hideAdminActor = $maskAdminActor ?? ! auth()->user()->can('graduation_registration_review');
        $events = $registration->logs->map(fn ($log) => [
            'action' => $log->action === 'revision_requested' ? 'needs_review' : $log->action,
            'label' => $log->action_label,
            'time' => ($log->performed_at ?? $log->created_at)?->translatedFormat('d M Y, H:i') . ' WIB',
            'actor' => \App\Support\ReviewHistoryActor::displayName($log->performer, $log->action, $hideAdminActor),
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
        <div class="campus-card p-4 text-sm font-semibold text-slate-800">
            {{ $registration->graduation_period ?? 'Periode tidak tersedia' }}
        </div>
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h2 class="break-words text-xl font-bold text-slate-900">{{ $registration->student_name }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $registration->student_number }} · {{ $registration->study_program ?: 'Program studi belum tersedia' }}</p>
            </div>
            <a href="{{ route('admin.graduation-registrations.index') }}" class="btn btn-secondary">Kembali ke Review Yudisium</a>
        </header>

        @include('graduation_registrations.partials.modern-errors')
        @include('sidang_ta_registrations.partials.detail-academic', ['graduationAcademic' => true])

        <div class="space-y-5">
            <div class="min-w-0 space-y-5">
                <!-- 1. Data Mahasiswa -->
                <section class="campus-card space-y-4 p-5 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="font-bold text-slate-800">Data pendaftaran</h3>
                            <p class="mt-1 text-xs text-slate-500">Dikirim: {{ $registration->submitted_at ? $registration->submitted_at->translatedFormat('d M Y, H:i') . ' WIB' : 'Belum tersedia' }}</p>
                        </div>
                        <x-status-badge :status="$registration->status" :label="$registration->status_label" />
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <section class="min-w-0 rounded-xl border border-slate-200 p-4">
                            <h4 class="mb-3 font-bold text-slate-800">Data Mahasiswa</h4>
                            <dl class="space-y-3 text-sm">
                                @foreach([
                                    'NIM' => $registration->student_number,
                                    'Nama Mahasiswa' => $registration->student_name,
                                    'Program Studi' => $registration->study_program,
                                    'Email Mahasiswa' => $registration->student_email ?? auth()->user()->email,
                                    'Email Pribadi' => $registration->personal_email,
                                    'No. HP Mahasiswa' => $registration->student_phone,
                                    'No. HP Orang Tua' => $registration->parent_phone,
                                    'Nama Dosen Wali' => $registration->academic_advisor_name,
                                    'Kode Dosen Wali' => $registration->academic_advisor_code,
                                ] as $label => $value)
                                    <div>
                                        <dt class="text-xs text-slate-500">{{ $label }}</dt>
                                        <dd class="mt-1 break-words font-medium text-slate-800">{{ $value ?? '—' }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </section>
                        <section class="min-w-0 rounded-xl border border-slate-200 p-4">
                            <h4 class="mb-3 font-bold text-slate-800">Ringkasan Pengajuan</h4>
                            <dl class="space-y-3 text-sm">
                                <div>
                                    <dt class="text-xs text-slate-500">Periode Yudisium</dt>
                                    <dd class="mt-1 break-words font-medium text-slate-800">{{ $registration->graduation_period ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500">Pengajuan Predikat</dt>
                                    <dd class="mt-1 font-medium text-slate-800">{{ $registration->honors_predicate_label }}</dd>
                                </div>
                                @if($registration->honors_predicate && $registration->honors_predicate !== 'none')
                                    <div>
                                        <dt class="text-xs text-slate-500">Kriteria Tambahan</dt>
                                        <dd class="mt-1 break-words font-medium text-slate-800">{{ $registration->predicate_criteria_label }}</dd>
                                    </div>
                                @endif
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

                <!-- 3. Judul Tugas Akhir -->
                <div class="campus-card">
                    <div class="px-5 py-3.5 border-b border-slate-100">
                        <h3 class="text-base font-bold text-slate-900">Judul Tugas Akhir</h3>
                    </div>
                    <div class="px-5 py-4 space-y-1">
                        <div class="detail-row">
                            <span class="detail-label">Judul TA</span>
                            <span class="detail-value break-words font-medium">{{ $registration->thesis_title_id ?: 'Belum tersedia' }}</span>
                        </div>
                    </div>
                </div>

                <!-- 4. Pembimbing & Penguji -->
                <div class="campus-card">
                    <div class="px-5 py-3.5 border-b border-slate-100">
                        <h3 class="text-base font-bold text-slate-900">Pembimbing & Penguji</h3>
                    </div>
                    <div class="px-5 py-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6">
                            <div>
                                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2">Pembimbing</h4>
                                <div class="detail-row">
                                    <span class="detail-label">Pembimbing 1</span>
                                    <span class="detail-value break-words">{{ $registration->advisor_1_name ?? '-' }} {{ $registration->advisor_1_code ? '('.$registration->advisor_1_code.')' : '' }}</span>
                                </div>
                                <div class="detail-row">
                                    <span class="detail-label">Pembimbing 2</span>
                                    <span class="detail-value break-words">{{ $registration->advisor_2_name ?? '-' }} {{ $registration->advisor_2_code ? '('.$registration->advisor_2_code.')' : '' }}</span>
                                </div>
                            </div>
                            <div>
                                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-2">Penguji</h4>
                                @foreach([1, 2, 3] as $i)
                                <div class="detail-row">
                                    <span class="detail-label">Penguji {{ $i }}</span>
                                    <span class="detail-value break-words">{{ $registration->{"examiner_{$i}_name"} ?? '-' }} {{ $registration->{"examiner_{$i}_code"} ? '('.$registration->{"examiner_{$i}_code"}.')' : '' }}</span>
                                </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 5. Data Akademik dari Sistem -->
                <div class="campus-card">
                    <div class="px-5 py-3.5 border-b border-slate-100">
                        <h3 class="text-base font-bold text-slate-900">Data Akademik (Sistem Kampus)</h3>
                    </div>
                    <div class="px-5 py-4">
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div class="text-center p-3 bg-slate-50 rounded-xl border border-slate-100">
                                <p class="text-xs text-slate-500 font-medium">Nilai TA Terbaru</p>
                                <p class="text-xl font-bold text-slate-800 mt-1">
                                    {{ !is_null($registration->tak_score) ? (int)$registration->tak_score : '-' }}
                                </p>
                            </div>
                            <div class="text-center p-3 bg-slate-50 rounded-xl border border-slate-100">
                                <p class="text-xs text-slate-500 font-medium">Skor EPRT</p>
                                <p class="text-xl font-bold text-slate-800 mt-1">
                                    {{ !is_null($registration->eprt_score) ? number_format($registration->eprt_score, 0) : '-' }}
                                </p>
                            </div>
                            <div class="text-center p-3 bg-slate-50 rounded-xl border border-slate-100">
                                <p class="text-xs text-slate-500 font-medium">Status Sidang Tingkat 3</p>
                                <p class="text-sm font-semibold text-slate-800 mt-1">
                                    @if($registration->level_3_exam_status)
                                        <span class="badge {{ $registration->level_3_exam_status === 'passed' ? 'badge-success' : 'badge-warning' }}">
                                            {{ $registration->level_3_exam_status === 'passed' ? 'Lulus' : 'Belum Lulus' }}
                                        </span>
                                    @else
                                        -
                                    @endif
                                </p>
                            </div>
                            <div class="text-center p-3 bg-slate-50 rounded-xl border border-slate-100">
                                <p class="text-xs text-slate-500 font-medium">Approval Foto i-Basila</p>
                                <p class="text-sm font-semibold text-slate-800 mt-1">
                                    @if($registration->ibasila_photo_approval_status)
                                        <span class="badge {{ $registration->ibasila_photo_approval_status === 'approved' ? 'badge-success' : ($registration->ibasila_photo_approval_status === 'rejected' ? 'badge-danger' : 'badge-warning') }}">
                                            {{ $registration->ibasila_photo_approval_status === 'approved' ? 'Disetujui' : ($registration->ibasila_photo_approval_status === 'rejected' ? 'Ditolak' : 'Menunggu verifikasi') }}
                                        </span>
                                    @else
                                        -
                                    @endif
                                </p>
                            </div>
                        </div>

                        @if($registration->failed_courses && count($registration->failed_courses) > 0)
                        <div class="mt-4 p-4 bg-rose-50 border border-rose-200 rounded-lg">
                            <label class="text-xs font-bold text-rose-800 mb-2 block">Mata Kuliah Belum Lulus</label>
                            <ul class="mt-2 space-y-1 text-xs text-rose-700">
                                @foreach($registration->failed_courses as $course)
                                <li class="flex items-start gap-2">
                                    <span class="font-mono bg-rose-100 px-2 py-0.5 rounded">{{ $course['course_code'] ?? '-' }}</span>
                                    <span>{{ $course['course_name'] ?? '-' }}</span>
                                </li>
                                @endforeach
                            </ul>
                        </div>
                        @endif

                        @if($registration->retaken_courses && count($registration->retaken_courses) > 0)
                        <div class="mt-4 p-4 bg-amber-50 border border-amber-200 rounded-lg">
                            <label class="text-xs font-bold text-amber-800 mb-2 block">Mata Kuliah Mengulang</label>
                            <ul class="mt-2 space-y-1 text-xs text-amber-700">
                                @foreach($registration->retaken_courses as $course)
                                <li class="flex items-start gap-2">
                                    <span class="font-mono bg-amber-100 px-2 py-0.5 rounded">{{ $course['course_code'] ?? '-' }}</span>
                                    <span>{{ $course['course_name'] ?? '-' }} (Attempt: {{ $course['attempt'] ?? '-' }})</span>
                                </li>
                                @endforeach
                            </ul>
                        </div>
                        @endif

                        <div class="mt-4 text-xs text-slate-500">
                            <p>Terakhir di-sync: {{ $registration->last_synced_at?->format('d/m/Y H:i') ?? 'Belum pernah sync' }}</p>
                        </div>

                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-4 pt-4 border-t border-slate-200">
                            <div class="text-center p-3 bg-slate-50 rounded-xl border border-slate-100">
                                <p class="text-xs text-slate-500 font-medium">Tgl Sidang</p>
                                <p class="text-sm font-semibold text-slate-800 mt-1">{{ $registration->exam_date?->format('d/m/Y') ?? '-' }}</p>
                            </div>
                            <div class="text-center p-3 bg-slate-50 rounded-xl border border-slate-100">
                                <p class="text-xs text-slate-500 font-medium">Batas Revisi</p>
                                <p class="text-sm font-semibold text-slate-800 mt-1">{{ $registration->revision_deadline?->format('d/m/Y') ?? '-' }}</p>
                            </div>
                            <div class="text-center p-3 bg-slate-50 rounded-xl border border-slate-100" colspan="2">
                                <p class="text-xs text-slate-500 font-medium">Selesai Revisi</p>
                                <p class="text-sm font-semibold text-slate-800 mt-1">{{ $registration->revision_completion_date?->format('d/m/Y') ?? '-' }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <section class="campus-card space-y-4 p-5">
                    <h3 class="text-lg font-bold text-slate-800">Dokumen pengajuan</h3>
                    <div data-yudisium-document-grid class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                        @foreach($documentTypes as $type => $label)
                            @include('admin.graduation_registrations.partials.review-document', [
                                'document' => $registration->getDocumentByType($type),
                                'reviewable' => auth()->user()->can('graduation_registration_review'),
                                'requiredDocument' => true,
                                'legacyDocuments' => true,
                            ])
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

                        @if($registration->predicate_document_path && auth()->user()->can('graduation_registration_review'))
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

            <!-- Sidebar / Review Action Box -->
            <aside class="min-w-0 space-y-5">
                <!-- Form Review (jika belum final) -->
                @can('graduation_registration_review')
                    @if($registration->isReviewable())
                        <form action="{{ route('admin.graduation-registrations.review', $registration) }}" method="POST" class="campus-card space-y-4 p-5">
                            @csrf
                            <h3 class="font-bold text-slate-800">Keputusan petugas</h3>
                            @php($notes = old('review_notes', $registration->review_notes))
                            <label class="campus-label">Catatan untuk mahasiswa
                                <textarea name="review_notes" maxlength="2000" class="campus-input min-h-24">{{ is_string($notes) ? $notes : '' }}</textarea>
                            </label>
                            <div class="flex flex-wrap justify-end gap-2">
                                <button type="submit" name="status" value="needs_review" class="btn btn-secondary"><x-action-icon name="edit" /> Minta Revisi</button>
                                <button type="submit" name="status" value="rejected" class="btn btn-secondary"><x-action-icon name="x" /> Tolak</button>
                                <button type="button" class="btn btn-primary" x-on:click="$dispatch('open-modal', 'approve-yudisium')"><x-action-icon name="check" /> Setujui</button>
                            </div>
                            @include('admin.graduation_registrations.partials.approval-confirmation')
                        </form>
                    @endif
                @endcan

                <!-- Combined Card: Review Terakhir & Timeline Riwayat Status -->
                <div class="campus-card">
                    <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                        <h3 class="text-sm font-semibold text-slate-800 flex items-center gap-2">
                            Riwayat Status
                        </h3>

                    </div>

                    <div class="px-5 py-4 space-y-5">
                        <!-- Review Terakhir -->
                        @if($registration->reviewed_at)
                        <div class="pb-4 border-b border-slate-100">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2.5">Review Terakhir</p>
                            <div class="space-y-1.5 bg-slate-50 p-3 rounded-xl border border-slate-100">
                                <div class="detail-row">
                                    <span class="detail-label">Reviewer</span>
                                    <span class="detail-value break-words">{{ \App\Support\ReviewHistoryActor::reviewerName($registration->reviewer, $hideAdminActor) }}</span>
                                </div>
                                <div class="detail-row">
                                    <span class="detail-label">Waktu</span>
                                    <span class="detail-value break-words">{{ $registration->reviewed_at->translatedFormat('d M Y, H:i') }} WIB</span>
                                </div>
                               
                            </div>
                        </div>
                        @endif

                        <x-sidang-ta.status-timeline :events="$events" />
                    </div>
                </div>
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

    <!-- Script Review Dokumen Yudisium (Tahap 2B) -->
    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
