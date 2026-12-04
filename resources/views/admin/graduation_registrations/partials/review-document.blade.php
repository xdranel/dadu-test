@php
    $available = $document && \Illuminate\Support\Facades\Storage::disk($document->storage_disk ?: (($legacyDocuments ?? false) ? 'public' : 'local'))->exists($document->file_path);
    $state = !$document ? 'missing' : (!$available ? 'unavailable' : $document->status);
    [$tone, $stateLabel] = match ($state) {
        'verified' => ['border-emerald-200 bg-emerald-50 text-emerald-900', 'Terverifikasi'],
        'rejected' => ['border-amber-200 bg-amber-50 text-amber-900', 'Perlu perbaikan'],
        'missing' => ['border-orange-200 bg-orange-50 text-orange-900', 'Dokumen belum tersedia'],
        'unavailable' => ['border-orange-200 bg-orange-50 text-orange-900', 'Berkas tidak ditemukan'],
        default => ['border-slate-200 bg-slate-50 text-slate-800', 'Menunggu verifikasi'],
    };
@endphp
<article data-document-review-state="{{ $state }}" class="min-w-0 scroll-mt-24 space-y-3 rounded-xl border p-4 {{ $tone }}">
    <div>
        <h4 class="text-sm font-bold leading-relaxed">{{ $label }}</h4>
        @if($document)
            <p class="mt-1 break-words text-xs opacity-80">{{ $document->file_name }} · {{ $document->file_size_human }}</p>
        @endif
        <span data-document-state-label class="mt-2 inline-flex rounded-full border border-current bg-white/60 px-2 py-1 text-xs font-semibold">{{ $stateLabel }}</span>
        @unless($requiredDocument)
            <p class="mt-2 text-xs">Lampiran di luar persyaratan pengajuan saat ini.</p>
        @endunless
        @if($document?->notes)
            <p data-document-notes class="mt-2 whitespace-pre-line break-words text-xs">{{ $document->notes }}</p>
        @endif
    </div>
    @if($available)
        <a data-document-preview class="btn btn-secondary"
           href="{{ route('graduation-registration-documents.preview', $document) }}"
           data-preview-url="{{ route('graduation-registration-documents.preview', $document) }}"
           data-download-url="{{ route('graduation-registration-documents.download', $document) }}"
           data-file-name="{{ $document->file_name }}" data-file-type="{{ $document->file_type }}"
           x-on:click.prevent="$dispatch('sidang-ta-preview', $el.dataset)" target="_blank" rel="noopener"
           aria-haspopup="dialog"><x-action-icon /> Lihat berkas</a>
    @elseif($document)
        <p role="alert" class="text-xs font-semibold">Berkas tidak ditemukan. Dokumen belum dapat diverifikasi.</p>
    @endif
    @if($document)
        @include('sidang_ta_registrations.admin.partials.document-review-form', [
            'documentReviewUrl' => route('graduation-registration-documents.review', $document),
            'documentReviewVersionField' => 'version',
            'documentReviewNotesLimit' => ($legacyDocuments ?? false) ? 500 : 2000,
            'documentReviewNotesLabel' => ($legacyDocuments ?? false) ? 'Catatan dokumen' : null,
        ])
    @endif
</article>
