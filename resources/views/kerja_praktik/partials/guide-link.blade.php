@if($guide->file_path)
    <a class="font-semibold text-rose-700 underline" href="{{ route('kerja-praktik-guides.media', $guide) }}" target="_blank" rel="noopener">{{ $guide->link_label ?: $fallback }}</a>
@endif
@if($guide->url)
    <a class="font-semibold text-rose-700 underline" href="{{ $guide->url }}" target="_blank" rel="noopener noreferrer">{{ $guide->link_label ?: $fallback }}</a>
@endif
@if($guide->description)<p class="mt-1 text-slate-600">{{ $guide->description }}</p>@endif
