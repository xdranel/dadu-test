@forelse(($guides[$slot] ?? collect()) as $guide)
    <aside class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm space-y-2" data-form-guide="{{ $slot }}">
        <p class="font-semibold text-slate-800">{{ $guide->title }}</p>
        @if($guide->description)<p class="whitespace-pre-line text-slate-600">{{ $guide->description }}</p>@endif
        @if($guide->file_path)
            @php
                $previewUrl = route($mediaRoute ?? 'sidang-ta-guides.media', $guide);
                $downloadUrl = isset($downloadRoute) ? route($downloadRoute, $guide) : '';
            @endphp
            <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="block text-red-700 underline"
               @if($preview ?? false)
                   data-document-preview data-preview-url="{{ $previewUrl }}"
                   data-download-url="{{ $downloadUrl }}" data-file-name="{{ $guide->title }}"
                   data-file-type="{{ $guide->mime_type === 'application/pdf' ? 'pdf' : 'png' }}"
                   aria-haspopup="dialog" x-on:click.prevent="$dispatch('sidang-ta-preview', $el.dataset)"
               @endif>
                @if(in_array($guide->mime_type, ['image/png', 'image/jpeg'], true))
                    <img src="{{ $previewUrl }}" alt="{{ $guide->title }}" loading="lazy" class="max-h-64 max-w-full rounded border border-slate-200">
                @else Lihat contoh PDF @endif
            </a>
            @if($downloadUrl)
                <a href="{{ $downloadUrl }}" class="block text-red-700 underline">Unduh {{ $guide->file_name }}</a>
            @endif
        @endif
        @if($guide->url && filter_var($guide->url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($guide->url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))
            <a href="{{ $guide->url }}" target="_blank" rel="noopener noreferrer" class="block text-red-700 underline">{{ $guide->link_label ?: 'Buka panduan' }}</a>
        @endif
    </aside>
@empty
    <p class="mt-3 text-sm text-slate-500">{{ 'Contoh belum diatur.' }}</p>
@endforelse
