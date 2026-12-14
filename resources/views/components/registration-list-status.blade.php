@props(['current' => null, 'currentStatus' => null])

@php
    $tone = match ($currentStatus) {
        'submitted' => 'bg-status-submitted-bg text-status-submitted-text ring-status-submitted-border',
        'needs_review' => 'bg-status-needsReview-bg text-status-needsReview-text ring-status-needsReview-border',
        'rejected' => 'bg-status-rejected-bg text-status-rejected-text ring-status-rejected-border',
        default => 'bg-slate-100 text-slate-600 ring-slate-300',
    };
@endphp

<div class="flex flex-wrap items-end gap-2">
    <label class="campus-label">
        <span @class(['sr-only' => $current !== null])>Status pengajuan pilihan</span>
        <select @class(['campus-select mt-1' => $current === null,
            'whitespace-nowrap rounded-md border-0 py-1 pl-2.5 pr-8 text-xs font-semibold ring-1 '.$tone => $current !== null])
            name="status" x-model="status" @required($current !== null)>
            <option value="">{{ $current ?? 'Biarkan status pengajuan' }}</option>
            <option class="bg-white text-slate-800" value="submitted">Menunggu Peninjauan</option>
            <option class="bg-white text-slate-800" value="needs_review">Perlu Revisi</option>
            <option class="bg-white text-slate-800" value="rejected">Ditolak</option>
        </select>
    </label>
    <label class="campus-label" x-show="status === 'needs_review' || status === 'rejected'" x-cloak>
        Alasan revisi atau penolakan
        <input name="review_notes" class="campus-input mt-1" maxlength="2000"
               :required="status === 'needs_review' || status === 'rejected'"
               :disabled="status !== 'needs_review' && status !== 'rejected'">
    </label>
</div>
