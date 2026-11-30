<x-app-layout>
    <x-slot name="header">Detail Pengajuan Yudisium</x-slot>

    @php
        $historyLabels = [
            'submitted' => 'Pengajuan pendaftaran Yudisium dikirim',
            'resubmitted' => 'Pengajuan revisi dikirim',
            'needs_review' => 'Pengajuan diminta revisi',
            'revision_requested' => 'Pengajuan diminta revisi',
            'approved' => 'Pengajuan disetujui',
            'rejected' => 'Pengajuan ditolak',
        ];
        $events = $registration->logs
            ->whereIn('action', array_keys($historyLabels))
            ->map(static fn ($log) => [
                'action' => $log->action === 'revision_requested' ? 'needs_review' : $log->action,
                'label' => $historyLabels[$log->action],
                'time' => $log->performed_at?->format('d/m/Y H:i'),
                'notes' => $log->notes,
            ]);
        $documentLabels = \App\Support\GraduationRequirements::allDocumentLabels();
    @endphp

    <div x-data class="space-y-5">
        @include('graduation_registrations.partials.modern-errors')
        @include('graduation_registrations.partials.submission-summary', [
            'backUrl' => route('graduation-registrations.index'),
            'backLabel' => 'Kembali ke pendaftaran',
            'revisionUrl' => $registration->status === 'needs_review' ? route('graduation-registrations.edit', $registration) : null,
        ])

        @if(filled($registration->review_notes))
            <section class="campus-card p-4 sm:p-5">
                <h2 class="font-bold text-slate-900">Catatan pengajuan</h2>
                <p class="mt-2 whitespace-pre-line break-words text-sm text-slate-700">{{ $registration->review_notes }}</p>
            </section>
        @endif

        <section class="campus-card space-y-4 p-4 sm:p-5">
            <h2 class="text-lg font-bold text-slate-900">Berkas pengajuan</h2>
            <div class="grid gap-3 lg:grid-cols-2">
                @forelse($registration->documents as $document)
                    @include('graduation_registrations.partials.submission-document', [
                        'label' => $documentLabels[$document->document_type] ?? $document->document_type,
                    ])
                @empty
                    <p class="text-sm text-slate-500">Belum ada berkas tersimpan.</p>
                @endforelse
            </div>
        </section>
        <section class="campus-card space-y-4 p-4 sm:p-5">
            <h2 class="text-lg font-bold text-slate-900">Riwayat pengajuan</h2>
            <x-sidang-ta.status-timeline :events="$events" empty-message="Belum ada riwayat pengajuan." />
        </section>
    </div>
    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
