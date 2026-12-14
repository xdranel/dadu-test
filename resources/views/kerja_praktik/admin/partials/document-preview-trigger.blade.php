@php
    $previewDocuments = [];
    foreach ($documentKeys as $key) {
        $path = data_get($application->documents, $key);
        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('private')->exists($path)) continue;
        $review = $application->documentReviews->firstWhere('document_key', $key);
        $label = $documentLabels[$key] ?? $key;
        $currentVersionEvent = $review?->events?->whereIn('event_type', ['submitted', 'resubmitted'])->last();
        $reviewEvents = $review?->events?->map(fn ($event) => ['type' => $event->event_type, 'notes' => $event->notes, 'at' => $event->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'), 'previewUrl' => in_array($event->event_type, ['submitted', 'resubmitted'], true) ? route('admin.kerja-praktik.document-version-preview', $event) : null])->values()->toArray() ?? [];
        $previewDocuments[] = [
            'key' => $key,
            'label' => $label,
            'fileName' => $label.'.pdf',
            'previewUrl' => route('admin.kerja-praktik.document-preview', ['application' => $application, 'key' => $key]),
            'downloadUrl' => route('kerja-praktik.download', ['type' => 'application', 'id' => $application->id, 'key' => $key]),
            'reviewUrl' => route('admin.kerja-praktik.document-review', ['application' => $application, 'key' => $key]),
            'state' => $review?->status ?? 'pending',
            'stateLabel' => ['pending' => 'Menunggu peninjauan', 'verified' => 'Disetujui', 'revision_requested' => 'Perlu revisi', 'rejected' => 'Ditolak'][$review?->status ?? 'pending'] ?? 'Menunggu peninjauan',
            'note' => $review?->notes ?? '',
            'versionEventId' => $currentVersionEvent?->id,
            'reviewable' => in_array($application->status, ['diajukan', 'diproses_akademik'], true),
            'reviewEvents' => $reviewEvents,
        ];
    }
@endphp
@if($previewDocuments)
    <button type="button" @click="$dispatch('kp-document-preview', @js($previewDocuments))" aria-haspopup="dialog" aria-label="Lihat {{ $combinedLabel ?? ($documentLabels[$documentKeys[0]] ?? 'dokumen') }}" title="Lihat {{ $combinedLabel ?? ($documentLabels[$documentKeys[0]] ?? 'dokumen') }}" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-sky-200 bg-sky-50 text-sky-700 hover:bg-sky-100 focus:outline-none focus:ring-2 focus:ring-rose-500">
        <svg aria-hidden="true" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7-9.5-7-9.5-7Z"/><circle cx="12" cy="12" r="3" stroke-width="2"/></svg>
    </button>
@endif
