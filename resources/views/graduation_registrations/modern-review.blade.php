<x-app-layout>
    <x-slot name="header">Tinjau Pendaftaran Yudisium</x-slot>

    @php
        $requirements = \App\Support\GraduationRequirements::class;
        $steps = [1 => 'Data Dasar', 2 => 'Kelengkapan Dokumen', 3 => 'Predikat Kelulusan'];
        $documentTypes = $requirements::documentTypes($payload, $admission);
        $isRevision = $draft->source_registration_id !== null;
        $permission = $isRevision ? 'graduation_registration_update' : 'graduation_registration_create';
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

    <div class="grid items-start gap-5 lg:grid-cols-3">
        <div class="min-w-0 space-y-5 lg:col-span-2">
            @include('graduation_registrations.partials.modern-errors')

            <section class="campus-card p-5 sm:p-6">
                <h1 class="font-bold text-slate-800">{{ $isRevision ? 'Tinjau Revisi Yudisium' : 'Tinjau Pengajuan Yudisium' }}</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $draft->period?->name ?? '—' }}</p>
                @include('graduation_registrations.partials.form-guides', ['slot' => 'review'])
            </section>

            @foreach($steps as $step => $label)
                <section data-review-group="{{ $step }}" class="campus-card overflow-hidden">
                    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                        <h2 class="font-bold text-slate-800">{{ $label }}</h2>
                        @can($permission)
                            <a class="text-sm font-semibold text-rose-700 hover:underline"
                               href="{{ route('graduation-drafts.edit', [$draft, 'step' => $step]) }}">Ubah tahap {{ $step }}</a>
                        @endcan
                    </header>

                    <dl class="grid gap-3 px-5 py-4 text-sm sm:grid-cols-2 sm:px-6">
                        @foreach($requirements::fields($step) as $field => [$title, $type])
                            @continue(!$requirements::visible($field, $payload))
                            @php
                                $value = $payload[$field] ?? null;
                                $optionKey = is_bool($value) ? (int) $value : (string) $value;
                            @endphp
                            <div class="min-w-0">
                                <dt class="text-slate-600">{{ $title }}</dt>
                                <dd class="mt-1 break-words font-semibold text-slate-800">{{ $requirements::options($type)[$optionKey] ?? $value ?? '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <div class="px-5 sm:px-6">
                        @foreach($documentTypes as $type => $title)
                            @continue($requirements::documentStep($type) !== $step)
                            @php
                                $document = $draft->documents->firstWhere('document_type', $type);
                            @endphp
                            <div data-review-document="{{ $type }}" class="flex flex-col gap-3 border-t border-slate-100 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-800">{{ $title }}</p>
                                    <p class="mt-1 break-words text-xs text-slate-600">{{ $document?->file_name ?? 'Berkas belum diunggah' }}</p>
                                </div>
                                @if($document)
                                    <a class="btn btn-secondary shrink-0 self-start whitespace-nowrap !text-xs sm:self-auto" data-document-preview
                                       href="{{ route('graduation-draft-documents.preview', $document) }}"
                                       data-preview-url="{{ route('graduation-draft-documents.preview', $document) }}"
                                       data-download-url="{{ route('graduation-draft-documents.download', $document) }}"
                                       data-file-name="{{ $document->file_name }}" data-file-type="{{ $document->file_type }}"
                                       target="_blank" rel="noopener" aria-haspopup="dialog" aria-label="Lihat {{ $title }}"
                                       x-on:click.prevent="$dispatch('sidang-ta-preview', $el.dataset)">Lihat berkas</a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach

            <section class="campus-card space-y-4 p-5 sm:p-6" x-data="sidangTaConfirmation(@js($sendBlocked))" x-on:pageshow.window="sending = false">
                <h2 class="font-bold text-slate-800">Kirim Pengajuan</h2>
                <p class="text-sm text-slate-600">Periksa kembali periode, kontak, pembayaran, biodata, dan seluruh berkas sebelum mengirim.</p>

                @if($sendBlocked)
                    <div id="graduation-send-readiness" role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <p class="font-semibold">Pengajuan belum dapat dikirim</p>
                        <ul class="mt-2 list-inside list-disc space-y-1">
                            @foreach($blockers as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-2">
                        <a class="btn btn-secondary" href="{{ route('graduation-registrations.index') }}">Kembali ke pendaftaran</a>
                        @can($permission)
                            <a class="btn btn-secondary" href="{{ route('graduation-drafts.edit', $draft) }}">Kembali ke form</a>
                        @endcan
                    </div>
                    @can($permission)
                        <button class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50" type="button"
                                aria-haspopup="dialog" aria-controls="confirm-graduation"
                                @if($sendBlocked) aria-describedby="graduation-send-readiness" @endif
                                @disabled($sendBlocked) :disabled="sending || blocked"
                                x-on:click="$refs.confirmGraduation.showModal()">{{ $isRevision ? 'Kirim Revisi' : 'Kirim Pendaftaran' }}</button>
                    @endcan
                </div>

                @can($permission)
                    <dialog id="confirm-graduation" x-ref="confirmGraduation" aria-labelledby="graduation-consent-title"
                            aria-describedby="graduation-declaration" x-on:cancel="if (sending) $event.preventDefault()"
                            class="m-auto w-11/12 max-w-lg rounded-2xl border border-slate-200 bg-white p-5 text-slate-800 shadow-xl backdrop:bg-slate-900/50 sm:p-6">
                        <h2 id="graduation-consent-title" class="text-lg font-bold">Konfirmasi pengiriman</h2>
                        <form method="POST" action="{{ route('graduation-drafts.submit', $draft) }}" class="mt-4 space-y-4" x-on:submit="submit($event)">
                            @csrf
                            <input type="hidden" name="version" value="{{ $draft->version }}">
                            <label class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm leading-relaxed">
                                <input type="checkbox" name="declaration_accepted" value="1" x-model="accepted" required class="mt-1 rounded border-slate-300 text-rose-600">
                                <span id="graduation-declaration">Saya MENYATAKAN bahwa saya telah memastikan dan memeriksa kembali seluruh berkas telah lengkap dan sesuai dengan ketentuan. Jika berkas tidak lengkap, maka saya siap tidak disertakan pada yudisium periode terdekat.</span>
                            </label>
                            @include('sidang_ta_registrations.partials.wizard-error', ['field' => 'declaration_accepted'])
                            <div class="flex flex-wrap justify-end gap-3">
                                <button class="btn btn-secondary" type="button" autofocus :disabled="sending" x-on:click="$refs.confirmGraduation.close()">Periksa kembali</button>
                                <button class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50" type="submit" :disabled="!canConfirm" disabled
                                        x-text="sending ? 'Sedang mengirim…' : 'Ya, kirim pengajuan'">Ya, kirim pengajuan</button>
                            </div>
                        </form>
                    </dialog>
                @endcan
            </section>
        </div>

        @include('graduation_registrations.partials.modern-academic')
    </div>

    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
