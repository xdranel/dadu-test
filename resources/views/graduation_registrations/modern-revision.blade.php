<x-app-layout>
    <x-slot name="header">Perbaikan Pengajuan Yudisium</x-slot>

    @php($documentLabels = \App\Support\GraduationRequirements::allDocumentLabels())

    <div x-data class="space-y-5">
        @include('graduation_registrations.partials.modern-errors')
        @include('graduation_registrations.partials.submission-summary', [
            'heading' => 'Rekap perbaikan pengajuan Anda',
            'backUrl' => route('graduation-registrations.index'),
            'backLabel' => 'Kembali ke pendaftaran',
        ])

        @if(filled($registration->review_notes))
            <section class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-900">
                <h2 class="font-bold">Catatan petugas</h2>
                <p class="mt-2 whitespace-pre-line break-words text-sm">{{ $registration->review_notes }}</p>
            </section>
        @endif

        <section class="campus-card space-y-4 p-4 sm:p-5">
            <h2 class="text-lg font-bold text-slate-900">Berkas yang perlu diperbaiki</h2>
            <div class="grid gap-3 lg:grid-cols-2">
                @forelse($registration->documents->where('status', 'rejected') as $document)
                    @include('graduation_registrations.partials.submission-document', [
                        'label' => $documentLabels[$document->document_type] ?? $document->document_type,
                        'previewLabel' => 'Lihat berkas sebelumnya',
                    ])
                @empty
                    <p class="text-sm text-slate-500">Belum ada berkas yang ditandai untuk diperbaiki.</p>
                @endforelse
            </div>

            @if(!$registration->period?->revisionIsOpen())
                <p class="rounded-lg bg-slate-100 p-3 text-sm text-slate-700">Perbaikan tersedia selama jadwal verifikasi dibuka.</p>
            @endif
            <div class="flex flex-wrap items-start gap-3">
                @if($registration->period?->revisionIsOpen())
                    <form method="POST" action="{{ route('graduation-drafts.revision', $registration) }}">
                        @csrf
                        <button class="btn btn-primary">{{ $revisionDraft ? 'Lanjutkan perbaikan' : 'Mulai perbaikan' }}</button>
                    </form>
                @endif
                @if($revisionDraft)
                    <form method="POST" action="{{ route('graduation-drafts.destroy', $revisionDraft) }}">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="version" value="{{ $revisionDraft->version }}">
                        <button class="btn btn-secondary">Hapus draft revisi</button>
                    </form>
                @endif
            </div>
            @if($revisionDraft)
                <p class="text-xs text-slate-500">Jika pengajuan berubah selama perbaikan, hapus draft revisi dan mulai kembali.</p>
            @endif
        </section>
    </div>
    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
