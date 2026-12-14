@php
    $documentKeys = $documentKeys ?? [$documentKey];
    $documentStates = collect($documentKeys)->mapWithKeys(function ($key) use ($application) {
        $path = data_get($application->documents, $key);
        $review = $application->documentReviews->firstWhere('document_key', $key);
        $state = ! $path ? 'missing' : (! \Illuminate\Support\Facades\Storage::disk('private')->exists($path) ? 'unavailable' : ($review?->status ?? 'pending'));

        return [$key => $state];
    })->filter(fn ($state) => $state !== 'missing');
    $priority = ['unavailable', 'pending', 'revision_requested', 'rejected', 'verified'];
    $state = collect($priority)->first(fn ($candidate) => $documentStates->contains($candidate)) ?? 'missing';
    $stateLabels = ['pending' => 'Menunggu peninjauan', 'verified' => 'Disetujui', 'revision_requested' => 'Perlu revisi', 'rejected' => 'Ditolak', 'missing' => 'Tidak ada dokumen', 'unavailable' => 'File tidak ditemukan'];
    $stateClasses = ['pending' => 'border-slate-200 bg-slate-50 text-slate-600', 'verified' => 'border-emerald-200 bg-emerald-50 text-emerald-700', 'revision_requested' => 'border-amber-200 bg-amber-50 text-amber-700', 'rejected' => 'border-rose-200 bg-rose-50 text-rose-700', 'missing' => 'border-slate-200 bg-slate-50 text-slate-400', 'unavailable' => 'border-orange-200 bg-orange-50 text-orange-700'];
    $details = $documentStates->map(fn ($value, $key) => ($documentLabel ?? $key).' - '.($stateLabels[$value] ?? $value))->implode('; ');
    $tooltip = $details ?: (($documentLabel ?? 'Dokumen').' - '.$stateLabels['missing']);
    $iconPaths = ['pending' => 'M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z', 'verified' => 'm5 12 4 4L19 6', 'revision_requested' => 'M12 8v4m0 4h.01M10.3 3.9 2.7 17.2A2 2 0 0 0 4.4 20h15.2a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z', 'rejected' => 'm6 6 12 12M18 6 6 18', 'missing' => 'M12 5v14m-7-7h14', 'unavailable' => 'M12 9v4m0 4h.01M10.3 3.9 2.7 17.2A2 2 0 0 0 4.4 20h15.2a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z'];
@endphp
<span role="img" aria-label="{{ $tooltip }}" title="{{ $tooltip }}" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border {{ $stateClasses[$state] }}">
    <svg aria-hidden="true" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="{{ $iconPaths[$state] }}" /></svg>
</span>
<span class="mt-1 block max-w-32 text-center text-[10px] leading-tight text-slate-600">{{ $stateLabels[$state] }}</span>
