<div class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-5">
    <div class="min-w-0">
        <p class="text-sm font-semibold leading-relaxed text-slate-800">
            {{ $documentLabel }}
        </p>
        <p class="mt-1 break-words text-xs text-slate-500">
            {{ $document->file_name }} · {{ number_format(($document->file_size ?? 0) / 1024) }} KB
        </p>
        @include('sidang_ta_registrations.partials.document-review-status')
    </div>
    <a data-document-preview
       class="btn btn-secondary shrink-0 self-start whitespace-nowrap !text-xs no-underline sm:self-auto"
       href="{{ route($documentRoutePrefix.'.preview', $document) }}"
       data-preview-url="{{ route($documentRoutePrefix.'.preview', $document) }}"
       data-download-url="{{ route($documentRoutePrefix.'.download', $document) }}"
       data-file-name="{{ $document->file_name }}" data-file-type="{{ $document->file_type }}"
       target="_blank" rel="noopener" aria-haspopup="dialog"
       x-on:click.prevent="$dispatch('sidang-ta-preview', $el.dataset)">
        <x-action-icon /> Lihat berkas
    </a>
</div>
