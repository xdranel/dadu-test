<x-app-layout>
    <x-slot name="header">Peninjauan Pendaftaran Yudisium</x-slot>

    @php
        $requirements = \App\Support\GraduationRequirements::class;
        $reviewable = (int) $registration->requirements_version === 2 && $registration->status === 'submitted';
        $showReturnToReview = (int) $registration->requirements_version === 2 && in_array($registration->status, ['approved', 'rejected'], true);
        $returningApproval = $registration->status === 'approved';
        $checks = $admission['checks'] ?? [];
        if (isset($admission['ta2_krs'])) {
            $checks['ta2_krs'] = $admission['ta2_krs'];
        }
        $display = static fn ($value) => is_bool($value)
            ? ($value ? 'Ya' : 'Tidak')
            : (is_scalar($value) ? (string) $value : ($value === null ? 'Belum tersedia' : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        $events = $registration->logs->map(static function ($log) {
            $transition = $log->from_status || $log->to_status ? ($log->from_status ?? '—').' → '.($log->to_status ?? '—') : '';
            $metadata = $log->metadata ? json_encode($log->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';

            return [
                'action' => $log->action === 'revision_requested' ? 'needs_review' : $log->action,
                'label' => match ($log->action) {
                    'approval_cancelled' => 'Persetujuan dibatalkan',
                    'reopened' => 'Pengajuan dibuka kembali',
                    default => $log->action_label,
                },
                'time' => $log->performed_at?->format('d M Y H:i:s'),
                'actor' => $log->performer?->name ?? 'Sistem',
                'notes' => $log->notes,
                'details' => trim($transition."\n".$metadata),
            ];
        });
    @endphp

    <div x-data class="mx-auto max-w-6xl space-y-5">
        @include('graduation_registrations.partials.modern-errors')
        @if($registration->period)
            @include('graduation_registrations.partials.modern-schedule', ['schedulePeriod' => $registration->period])
        @endif
        @include('graduation_registrations.partials.submission-summary', [
            'summaryTitle' => 'Ringkasan Pengajuan',
            'backUrl' => route('admin.graduation-registrations.index'),
            'backLabel' => 'Kembali ke Review Yudisium',
        ])
        @if($registration->status === 'needs_review')
            <p role="status" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                Pengajuan sedang menunggu revisi mahasiswa. Berkas dapat dilihat. Peninjauan dibuka kembali setelah revisi dikirim.
            </p>
        @endif

        <div class="grid items-start gap-5 xl:grid-cols-3">
            <div class="min-w-0 space-y-5 xl:col-span-2">
                @foreach([1 => 'Data Dasar', 2 => 'Kelengkapan Dokumen', 3 => 'Predikat Kelulusan'] as $step => $title)
                    <section class="campus-card space-y-4 p-4 sm:p-5">
                        <h2 class="text-lg font-bold text-slate-900">Tahap {{ $step }} · {{ $title }}</h2>
                        <dl class="grid gap-4 text-sm sm:grid-cols-2">
                            @foreach($requirements::fields($step) as $field => [$label, $type])
                                @continue(!$requirements::visible($field, $payload))
                                @php
                                    $value = $payload[$field] ?? null;
                                    $optionKey = is_bool($value) ? (int) $value : (is_scalar($value) ? (string) $value : '');
                                @endphp
                                <div>
                                    <dt class="text-slate-500">{{ $label }}</dt>
                                    <dd class="mt-1 break-words font-medium text-slate-800">{{ $requirements::options($type)[$optionKey] ?? $display($value) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        @if($step === 2)
                            @include('graduation_registrations.partials.eprt-evidence', [
                                'history' => $admission['language']['history'] ?? [],
                                'taWaiver' => $admission['ta_waiver'] ?? null,
                            ])
                        @endif
                        @if($step > 1)
                            <div class="grid items-start gap-4 md:grid-cols-2">
                                @foreach($documentTypes as $documentType => $label)
                                    @continue($requirements::documentStep($documentType) !== $step)
                                    @include('graduation_registrations.partials.submission-document', [
                                        'document' => $registration->documents->firstWhere('document_type', $documentType),
                                        'label' => $label,
                                    ])
                                @endforeach
                            </div>
                        @endif
                    </section>
                @endforeach

                <section class="campus-card space-y-4 p-4 sm:p-5">
                    <h2 class="text-lg font-bold text-slate-900">Plagiasi artikel</h2>
                    <p class="text-sm text-slate-600">Batas plagiasi buku TA dan artikel ilmiah masing-masing {{ $requirements::MAX_PLAGIARISM }}%.</p>
                    <dl class="grid gap-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm sm:grid-cols-2">
                        @foreach(['Nilai awal mahasiswa' => $payload['article_plagiarism_percent'] ?? null, 'Nilai pemeriksaan saat ini' => $registration->article_plagiarism_percent] as $label => $value)
                            <div>
                                <dt class="text-slate-500">{{ $label }}</dt>
                                <dd class="mt-1 font-semibold text-slate-800">{{ $value === null ? $display($value) : $display($value).'%' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if($reviewable)
                        <form method="POST" action="{{ route('admin.graduation-registrations.plagiarism', $registration) }}" class="space-y-3">
                            @csrf
                            <input type="hidden" name="version" value="{{ $registration->lock_version }}">
                            <label class="campus-label">Hasil pemeriksaan (%)
                                <input class="campus-input mt-1" type="number" name="article_plagiarism_percent" min="0" max="100" step="0.01" value="{{ old('article_plagiarism_percent', $registration->article_plagiarism_percent) }}" required>
                            </label>
                            <label class="campus-label">Alasan koreksi
                                <textarea class="campus-input mt-1" name="reason" maxlength="2000" rows="2" required>{{ old('reason') }}</textarea>
                            </label>
                            <button class="btn btn-primary">Simpan koreksi artikel</button>
                        </form>
                    @endif
                </section>

                <section class="campus-card space-y-4 p-4 sm:p-5">
                    <h2 class="text-lg font-bold text-slate-900">Keputusan petugas</h2>
                    @if($reviewable)
                        @if($revisionBlockers !== [])
                            <details class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                                <summary class="cursor-pointer font-semibold">
                                    {{ isset($revisionBlockers['status']) ? 'Perbarui jadwal Verifikasi Berkas sebelum meminta revisi' : 'Selesaikan pemeriksaan dokumen sebelum meminta revisi' }}
                                </summary>
                                <ul class="mt-2 list-inside list-disc space-y-1 text-xs">
                                    @foreach($revisionBlockers as $message)<li>{{ $message }}</li>@endforeach
                                </ul>
                                @if(isset($revisionBlockers['status']))
                                    <a class="btn btn-secondary mt-3" href="{{ route('admin.graduation-periods.index') }}">Kelola Periode</a>
                                @endif
                            </details>
                        @endif
                        @if($approvalBlockers !== [])
                            <details class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                                <summary class="cursor-pointer font-semibold">Periksa persyaratan persetujuan</summary>
                                <ul class="mt-2 list-inside list-disc space-y-1 text-xs">
                                    @foreach($approvalBlockers as $message)<li>{{ $message }}</li>@endforeach
                                </ul>
                            </details>
                        @endif
                        <form method="POST" action="{{ route('admin.graduation-registrations.review', $registration) }}" class="space-y-3">
                            @csrf
                            <input type="hidden" name="version" value="{{ $registration->lock_version }}">
                            <label class="flex items-start gap-2 text-sm">
                                <input type="checkbox" name="is_free_of_sanction" value="1" @checked(old('is_free_of_sanction', $registration->is_free_of_sanction))>
                                Mahasiswa bebas sanksi
                            </label>
                            @if(($payload['honors_predicate'] ?? 'none') !== 'none')
                                <label class="flex items-start gap-2 text-sm">
                                    <input type="checkbox" name="cumlaude_verified_by_admin" value="1" @checked(old('cumlaude_verified_by_admin', $registration->cumlaude_verified_by_admin))>
                                    Persyaratan predikat telah diperiksa dan sesuai
                                </label>
                            @endif
                            <label class="campus-label">Catatan keputusan (wajib untuk revisi atau penolakan)
                                <textarea class="campus-input mt-1" name="review_notes" maxlength="2000" rows="3">{{ old('review_notes') }}</textarea>
                            </label>
                            <div class="flex flex-wrap justify-end gap-2">
                                <button class="btn btn-secondary disabled:cursor-not-allowed disabled:opacity-50" type="submit"
                                        name="status" value="needs_review" @disabled($revisionBlockers !== [])><x-action-icon name="edit" /> Minta Revisi</button>
                                <button class="btn btn-secondary" type="submit" name="status" value="rejected"><x-action-icon name="x" /> Tolak</button>
                                <button class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50" type="submit"
                                        name="status" value="approved" @disabled($approvalBlockers !== [])><x-action-icon name="check" /> Setujui</button>
                            </div>
                        </form>
                    @else
                        <x-status-badge :status="$registration->status" :label="$registration->status_label"/>
                        @if(filled($registration->review_notes))
                            <p class="whitespace-pre-line break-words text-sm text-slate-700">{{ $registration->review_notes }}</p>
                        @endif
                        @if($showReturnToReview)
                            @if($reviewWindowBlocker)
                                <p role="status" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">{{ $reviewWindowBlocker }}</p>
                            @endif
                            <div class="flex flex-wrap justify-end gap-2">
                                @if($reviewWindowBlocker)
                                    <a class="btn btn-secondary" href="{{ route('admin.graduation-periods.index') }}">Kelola Periode</a>
                                @endif
                                <button type="button" @disabled($reviewWindowBlocker !== null)
                                        x-on:click="$dispatch('open-modal', 'return-graduation-to-review')"
                                        class="btn btn-secondary disabled:cursor-not-allowed disabled:opacity-50">
                                    <x-action-icon name="reset" /> {{ $returningApproval ? 'Batalkan Persetujuan' : 'Buka Kembali Pengajuan' }}
                                </button>
                            </div>
                        @endif
                    @endif
                </section>

                <section class="campus-card space-y-4 p-4 sm:p-5">
                    <h2 class="text-lg font-bold text-slate-900">Riwayat Status</h2>
                    <x-sidang-ta.status-timeline :events="$events" empty-message="Belum ada riwayat pengajuan." />
                </section>
                <details class="campus-card p-4 sm:p-5">
                    <summary class="cursor-pointer font-semibold">Data pengiriman asli mahasiswa</summary>
                    <pre class="mt-3 overflow-auto whitespace-pre-wrap break-words text-xs">{{ json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                </details>
            </div>

            <aside class="min-w-0 space-y-4">
                <section class="campus-card p-4 sm:p-5">
                    <h2 class="font-bold text-slate-900">Snapshot akademik</h2>
                    <p class="mt-1 text-xs text-slate-500">Data pada waktu pengiriman pengajuan.</p>
                    <dl class="mt-4 space-y-3 text-sm">
                        @foreach(\App\Services\GraduationReviewExport::SNAPSHOT_COLUMNS as $label => $key)
                            <div>
                                <dt class="text-slate-500">{{ $label }}</dt>
                                <dd class="break-words font-medium text-slate-800">{{ $display($admission['snapshot'][$key] ?? null) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
                @if($checks !== [])
                    <section class="campus-card space-y-3 p-4 sm:p-5">
                        <h2 class="font-bold text-slate-900">Persyaratan Akademik</h2>
                        @foreach($checks as $key => $check)
                            @php
                                $value = $check['value'] ?? null;
                                [$tone, $statusText] = match (true) {
                                    $key === 'eprt' && ($admission['eprt']['mode'] ?? null) === 'waiver' => ['border-amber-200 bg-amber-50 text-amber-900', 'Perlu surat pemakluman'],
                                    ($check['passed'] ?? false) => ['border-emerald-200 bg-emerald-50 text-emerald-900', 'Memenuhi'],
                                    blank($value) || $value === 'Belum tersedia' => ['border-slate-200 bg-slate-50 text-slate-700', 'Data belum tersedia'],
                                    default => ['border-rose-200 bg-rose-50 text-rose-900', 'Belum memenuhi'],
                                };
                            @endphp
                            <article class="rounded-xl border p-3 text-sm {{ $tone }}">
                                <h3 class="font-semibold">{{ $check['label'] ?? 'Pemeriksaan akademik' }}</h3>
                                <p>{{ $statusText }} · {{ $display($value) }}</p>
                                @if(filled($check['message'] ?? null))
                                    <p class="mt-1 break-words text-xs">{{ $check['message'] }}</p>
                                @endif
                            </article>
                        @endforeach
                    </section>
                @endif
                <details class="campus-card p-4">
                    <summary class="cursor-pointer text-sm font-semibold">Snapshot akademik lengkap</summary>
                    <pre class="mt-3 overflow-auto whitespace-pre-wrap break-words text-xs">{{ json_encode($admission, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                </details>
            </aside>
        </div>
        @if($showReturnToReview && !$reviewWindowBlocker)
            <x-modal name="return-graduation-to-review" maxWidth="md" focusable>
                <div role="dialog" aria-modal="true" aria-labelledby="return-graduation-to-review-title">
                    <form method="POST"
                          action="{{ route($returningApproval ? 'admin.graduation-registrations.cancel-approval' : 'admin.graduation-registrations.reopen', $registration) }}"
                          class="space-y-4 p-6">
                        @csrf
                        <input type="hidden" name="version" value="{{ $registration->lock_version }}">
                        <h3 id="return-graduation-to-review-title" class="text-lg font-bold text-slate-800">
                            {{ $returningApproval ? 'Batalkan persetujuan?' : 'Buka kembali pengajuan?' }}
                        </h3>
                        <p class="text-sm text-slate-600">Pengajuan kembali menunggu peninjauan. Dokumen dan status verifikasinya tetap tersimpan.</p>
                        <div class="flex flex-wrap justify-end gap-2">
                            <button type="button" x-on:click="$dispatch('close-modal', 'return-graduation-to-review')" class="btn btn-secondary">Kembali</button>
                            <button type="submit" class="btn btn-primary">
                                {{ $returningApproval ? 'Ya, batalkan persetujuan' : 'Ya, buka kembali' }}
                            </button>
                        </div>
                    </form>
                </div>
            </x-modal>
        @endif
    </div>
    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
