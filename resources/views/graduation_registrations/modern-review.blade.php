<x-app-layout>
    <x-slot name="header">Tinjau Pendaftaran Yudisium</x-slot>

    @php
        $requirements = \App\Support\GraduationRequirements::class;
        $steps = [2 => 'Kelengkapan Dokumen', 3 => 'Predikat Kelulusan'];
        $documentTypes = $requirements::documentTypes($payload, $admission);
        $expanded = (bool) ($admission['expanded_requirements'] ?? false);
        $current = (bool) ($admission['current_requirements'] ?? true);
        $isRevision = $draft->source_registration_id !== null;
        $permission = $isRevision ? 'graduation_registration_update' : 'graduation_registration_create';
        $confirmLabel = $isRevision ? 'Ya, kirim revisi' : 'Ya, kirim pendaftaran';
        $scheduleBlocker = match (true) {
            $isRevision && !$draft->period?->revisionIsOpen() => 'Pengiriman revisi tersedia selama jadwal verifikasi aktif.',
            !$isRevision && !$draft->period?->isOpen() => 'Pendaftaran periode ini sudah ditutup atau belum dibuka.',
            default => null,
        };
        $blockers = array_merge(
            $scheduleBlocker ? [$scheduleBlocker] : [],
            $admission['blockers'],
            $requirements::completionErrors($payload, $admission, $draft->documents),
        );
        $sendBlocked = $blockers !== [];
    @endphp

    <div class="mx-auto max-w-6xl space-y-5">
        @include('graduation_registrations.partials.modern-errors')

        <section data-review-summary class="campus-card overflow-hidden">
            <header class="border-b border-rose-100 bg-rose-50/60 p-5 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-[#DA2D3B]">Pemeriksaan akhir{{ $isRevision ? ' · Revisi' : '' }}</p>
                        <h1 class="mt-1 text-xl font-bold text-slate-900">Tinjau sebelum kirim</h1>
                        <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600">Periksa kembali data dan seluruh berkas sebelum mengirim pendaftaran kepada petugas.</p>
                    </div>
                    <span class="rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">Belum dikirim</span>
                </div>
            </header>
            <div class="space-y-5 p-5 sm:p-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="min-w-0 rounded-xl bg-slate-50 p-4">
                        <p class="text-xs font-semibold text-slate-500">Mahasiswa</p>
                        <p class="mt-1 break-words text-base font-bold text-slate-900">{{ $student->name }}</p>
                        <p class="mt-1 break-words text-sm text-slate-600">{{ $student->student_number }} · {{ $student->study_program ?: 'Program studi belum tersedia' }}</p>
                    </div>
                    <div class="min-w-0 rounded-xl bg-slate-50 p-4">
                        <p class="text-xs font-semibold text-slate-500">Periode Yudisium</p>
                        <p class="mt-1 break-words text-base font-bold text-slate-900">{{ $draft->period?->name ?? '—' }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ count($documentTypes) }} dokumen dalam tinjauan{{ $isRevision ? ' · Periode pengajuan asal' : '' }}</p>
                    </div>
                </div>
                @include('graduation_registrations.partials.review-fields', ['step' => 1])
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                    <p class="text-xs leading-relaxed text-slate-500">Data dan berkas berasal dari draft yang tersimpan.</p>
                    @can($permission)
                        <a class="text-sm font-semibold text-[#DA2D3B] hover:underline" href="{{ route('graduation-drafts.edit', [$draft, 'step' => 1]) }}">Ubah data dasar</a>
                    @endcan
                </div>
                @include('graduation_registrations.partials.form-guides', ['slot' => 'review'])
            </div>
        </section>

        @include('graduation_registrations.partials.modern-academic', ['hideIdentity' => true])
        @include('graduation_registrations.partials.eprt-evidence', ['history' => $admission['language']['history'] ?? [], 'taWaiver' => $taWaiver ?? null])
        @include('graduation_registrations.partials.ta-biodata', ['taBiodata' => $admission['ta_biodata'] ?? [], 'registration' => null])

        @foreach($steps as $step => $label)
            @php
                $groupDocuments = array_filter($documentTypes, fn ($type) => $requirements::documentStep($type) === $step, ARRAY_FILTER_USE_KEY);
            @endphp
            <section data-review-group="{{ $step }}" class="campus-card overflow-hidden">
                <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                    <div>
                        <h2 class="text-base font-bold text-slate-800">{{ $label }}</h2>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Tahap {{ $step }}@if($groupDocuments) · {{ $draft->documents->whereIn('document_type', array_keys($groupDocuments))->count() }} berkas tersimpan @endif
                        </p>
                    </div>
                    @can($permission)
                        <a class="text-sm font-semibold text-[#DA2D3B] hover:underline"
                           href="{{ route('graduation-drafts.edit', [$draft, 'step' => $step]) }}">Ubah tahap {{ $step }}</a>
                    @endcan
                </header>

                <div class="px-5 py-4 sm:px-6">
                    @include('graduation_registrations.partials.review-fields')
                </div>

                <div class="divide-y divide-slate-100 px-5 sm:px-6">
                    @foreach($groupDocuments as $type => $title)
                        @php
                            $document = $draft->documents->firstWhere('document_type', $type);
                        @endphp
                        <div data-review-document="{{ $type }}" class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-5">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold leading-relaxed text-slate-800">{{ $title }}</p>
                                <p class="mt-1 break-words text-xs leading-relaxed text-slate-500">{{ $document?->file_name ?? 'Berkas belum diunggah' }}</p>
                                @if($document)
                                    <p class="mt-1 text-xs text-slate-500">{{ number_format(($document->file_size ?? 0) / 1024) }} KB</p>
                                @endif
                            </div>
                            @if($document && auth()->user()?->can('graduation_registration_read'))
                                <a class="btn btn-secondary shrink-0 self-start whitespace-nowrap !text-xs no-underline sm:self-auto" data-document-preview
                                   href="{{ route('graduation-draft-documents.preview', $document) }}"
                                   data-preview-url="{{ route('graduation-draft-documents.preview', $document) }}"
                                   data-download-url="{{ route('graduation-draft-documents.download', $document) }}"
                                   data-file-name="{{ $document->file_name }}" data-file-type="{{ $document->file_type }}"
                                   target="_blank" rel="noopener" aria-haspopup="dialog" aria-label="Lihat {{ $title }}"
                                   x-on:click.prevent="$dispatch('sidang-ta-preview', $el.dataset)"><x-action-icon /> Lihat berkas</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

        <section data-review-actions class="campus-card space-y-4 p-5 sm:p-6" x-data="sidangTaConfirmation(@js($sendBlocked))" x-on:pageshow.window="sending = false">
            <div>
                <h2 class="text-base font-bold text-slate-800">Sudah memeriksa semua data?</h2>
                <p class="mt-1 text-sm leading-relaxed text-slate-600">Pastikan periode, kontak, biodata, dan setiap berkas sudah benar. Anda masih dapat kembali ke form untuk memperbaikinya.</p>
            </div>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap gap-2">
                    @can($permission)
                        <a class="btn btn-secondary" href="{{ route('graduation-drafts.edit', $draft) }}">Kembali ke form</a>
                    @endcan
                    <a class="btn btn-secondary" href="{{ route('graduation-registrations.index') }}">Kembali ke pendaftaran</a>
                </div>
                @can($permission)
                    <button data-open-registration class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50 disabled:shadow-none" type="button"
                            aria-haspopup="dialog" aria-controls="confirm-graduation"
                            aria-disabled="{{ $sendBlocked ? 'true' : 'false' }}" :aria-disabled="sending || blocked ? 'true' : 'false'"
                            @if($sendBlocked) aria-describedby="graduation-send-readiness" @endif
                            @disabled($sendBlocked) :disabled="sending || blocked"
                            x-on:click="$refs.confirmGraduation.showModal()">{{ $isRevision ? 'Kirim Revisi' : 'Kirim Pendaftaran' }}</button>
                @endcan
            </div>

            @if($sendBlocked)
                <div id="graduation-send-readiness" data-review-blockers role="status" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900">
                    <p class="font-semibold">Persyaratan berikut belum terpenuhi</p>
                    <ul class="mt-2 list-inside list-disc space-y-1">
                        @foreach($blockers as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @can($permission)
                <dialog id="confirm-graduation" x-ref="confirmGraduation" aria-labelledby="graduation-consent-title"
                        aria-describedby="graduation-consent-description" x-on:cancel="if (sending) $event.preventDefault()"
                        class="m-auto w-11/12 max-w-lg rounded-2xl border border-slate-200 bg-white p-5 text-slate-800 shadow-xl backdrop:bg-slate-900/50 sm:p-6">
                    <h2 id="graduation-consent-title" class="text-lg font-bold">{{ $isRevision ? 'Kirim revisi pendaftaran?' : 'Kirim pendaftaran sekarang?' }}</h2>
                    <div id="graduation-consent-description" class="mt-3 space-y-3 text-sm leading-relaxed text-slate-600">
                        <p>Periksa kembali data dan seluruh dokumen. Setelah dikirim, pengajuan akan ditinjau oleh petugas.</p>
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-900">
                            <p class="font-semibold">Pastikan kembali</p>
                            <ul class="mt-2 list-inside list-disc space-y-1">
                                <li>Periode Yudisium dan nomor kontak sudah benar.</li>
                                <li>Data dan pilihan biodata sudah sesuai.</li>
                                <li>Seluruh berkas lengkap, benar, dan dapat dibaca.</li>
                            </ul>
                        </div>
                        <p>Jika masih ragu, pilih Periksa kembali. Perubahan setelah pengiriman mengikuti proses revisi yang tersedia.</p>
                    </div>
                    <form data-final-registration-form method="POST" action="{{ route('graduation-drafts.submit', $draft) }}" class="mt-5 flex flex-wrap justify-end gap-3" x-on:submit="submit($event)">
                        @csrf
                        <input type="hidden" name="version" value="{{ $draft->version }}">
                        <label class="flex w-full items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm leading-relaxed">
                            <input type="checkbox" name="declaration_accepted" value="1" x-model="accepted" required class="mt-1 rounded border-slate-300 text-rose-600"
                                   aria-describedby="error-declaration_accepted" aria-invalid="{{ $errors->has('declaration_accepted') ? 'true' : 'false' }}">
                            <span>Saya MENYATAKAN bahwa seluruh berkas persyaratan yudisium telah saya periksa dan pastikan kelengkapan, keaslian, serta kesesuaiannya dengan ketentuan yang berlaku. Apabila ditemukan ketidaksesuaian berkas, saya bersedia untuk tidak diikutsertakan dalam yudisium periode ini.</span>
                        </label>
                        @include('sidang_ta_registrations.partials.wizard-error', ['field' => 'declaration_accepted'])
                        <button data-cancel-registration class="btn btn-secondary" type="button" autofocus :disabled="sending" x-on:click="$refs.confirmGraduation.close()">Periksa kembali</button>
                        <button data-confirm-registration class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50 disabled:shadow-none" type="submit"
                                aria-disabled="true" :aria-disabled="!canConfirm ? 'true' : 'false'" :disabled="!canConfirm" disabled
                                x-text="sending ? 'Sedang mengirim…' : @js($confirmLabel)">{{ $confirmLabel }}</button>
                    </form>
                </dialog>
            @endcan
        </section>
    </div>

    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
