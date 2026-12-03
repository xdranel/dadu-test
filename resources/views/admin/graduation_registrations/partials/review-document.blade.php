@php
    $available = $document && \Illuminate\Support\Facades\Storage::disk($document->storage_disk ?: 'local')->exists($document->file_path);
    $state = !$document ? 'missing' : (!$available ? 'unavailable' : $document->status);
    [$tone, $stateLabel] = match ($state) {
        'verified' => ['border-emerald-200 bg-emerald-50 text-emerald-900', 'Terverifikasi'],
        'rejected' => ['border-amber-200 bg-amber-50 text-amber-900', 'Perlu perbaikan'],
        'missing' => ['border-orange-200 bg-orange-50 text-orange-900', 'Dokumen belum tersedia'],
        'unavailable' => ['border-orange-200 bg-orange-50 text-orange-900', 'Berkas tidak ditemukan'],
        default => ['border-slate-200 bg-slate-50 text-slate-800', 'Menunggu verifikasi'],
    };
@endphp
<article data-document-review-state="{{ $state }}" class="min-w-0 space-y-3 rounded-xl border p-4 {{ $tone }}">
    <div>
        <h4 class="text-sm font-bold leading-relaxed">{{ $label }}</h4>
        @if($document)
            <p class="mt-1 break-words text-xs">{{ $document->file_name }} · {{ $document->file_size_human }}</p>
        @endif
        <span class="mt-2 inline-flex rounded-full border border-current bg-white/60 px-2 py-1 text-xs font-semibold">{{ $stateLabel }}</span>
        @unless($requiredDocument)
            <p class="mt-2 text-xs">Lampiran di luar persyaratan pengajuan saat ini.</p>
        @endunless
        @if($document?->notes)
            <p class="mt-2 whitespace-pre-line break-words text-xs">{{ $document->notes }}</p>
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
    @endif
    @if($document && $reviewable && $requiredDocument)
        <form class="grid gap-3 border-t border-slate-200 pt-3 sm:grid-cols-3" method="POST" action="{{ route('graduation-registration-documents.review', $document) }}">
            @csrf
            <input type="hidden" name="version" value="{{ $registration->lock_version }}">
            <label class="campus-label">Penilaian
                <select class="campus-select mt-1" name="status">
                    @foreach(['pending' => 'Menunggu', 'verified' => 'Sesuai', 'rejected' => 'Perlu perbaikan'] as $status => $statusLabel)
                        <option value="{{ $status }}" @selected($document->status === $status) @disabled($status === 'verified' && !$available)>{{ $statusLabel }}</option>
                    @endforeach
                </select>
            </label>
            <label class="campus-label sm:col-span-2">Catatan (wajib bila perlu perbaikan)
                <textarea class="campus-input mt-1" rows="2" name="notes" maxlength="2000">{{ $document->notes }}</textarea>
            </label>
            <div class="sm:col-span-3"><button class="btn btn-secondary">Simpan penilaian dokumen</button></div>
        </form>
    @endif
</article>
