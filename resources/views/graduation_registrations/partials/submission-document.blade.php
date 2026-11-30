@php
    $tone = match ($document?->status) {
        'verified' => 'border-emerald-200 bg-emerald-50',
        'rejected' => 'border-rose-200 bg-rose-50',
        'pending' => 'border-amber-200 bg-amber-50',
        default => 'border-slate-200 bg-slate-50',
    };
@endphp
<article class="space-y-3 rounded-xl border p-4 {{ $tone }}">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h3 class="break-words text-sm font-semibold text-slate-900">{{ $label }}</h3>
            @if($document)
                <p class="mt-1 break-all text-xs text-slate-600">{{ $document->file_name }} · {{ $document->file_size_human }}</p>
            @endif
        </div>
        <span class="badge {{ $document?->status_badge ?? 'badge-info' }}">{{ $document?->status_label ?? 'Belum diunggah' }}</span>
    </div>
    @if($document)
        <div class="flex flex-wrap gap-2">
            <a class="btn btn-secondary" data-document-preview aria-haspopup="dialog" target="_blank" rel="noopener"
               href="{{ route('graduation-registration-documents.preview', $document) }}"
               data-preview-url="{{ route('graduation-registration-documents.preview', $document) }}"
               data-download-url="{{ route('graduation-registration-documents.download', $document) }}"
               data-file-name="{{ $document->file_name }}" data-file-type="{{ $document->file_type }}"
               x-on:click.prevent="$dispatch('sidang-ta-preview', $el.dataset)">{{ $previewLabel ?? 'Lihat berkas' }}</a>
            @if($reviewable ?? false)
                <a class="btn btn-secondary" href="{{ route('graduation-registration-documents.download', $document) }}">Unduh</a>
            @endif
        </div>
        @if(filled($document->notes) && !($reviewable ?? false))
            <p class="whitespace-pre-line break-words text-sm text-slate-700">{{ $document->notes }}</p>
        @endif
        @if($reviewable ?? false)
            <form class="grid gap-3 border-t border-slate-200 pt-3 sm:grid-cols-3" method="POST" action="{{ route('graduation-registration-documents.review', $document) }}">
                @csrf
                <input type="hidden" name="version" value="{{ $registration->lock_version }}">
                <label class="campus-label">Penilaian
                    <select class="campus-select mt-1" name="status">
                        @foreach(['pending' => 'Menunggu', 'verified' => 'Sesuai', 'rejected' => 'Perlu perbaikan'] as $status => $statusLabel)
                            <option value="{{ $status }}" @selected($document->status === $status)>{{ $statusLabel }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="campus-label sm:col-span-2">Catatan (wajib bila perlu perbaikan)
                    <textarea class="campus-input mt-1" rows="2" name="notes" maxlength="2000">{{ $document->notes }}</textarea>
                </label>
                <div class="sm:col-span-3"><button class="btn btn-secondary">Simpan penilaian dokumen</button></div>
            </form>
        @endif
    @endif
</article>
