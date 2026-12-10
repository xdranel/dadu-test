@php
    $reviewState = $document instanceof \App\Models\SidangTaRegistrationDocument ? $document->reviewStatus() : $document->status;
    $reviewLabel = \App\Models\SidangTaRegistrationDocument::REVIEW_LABELS[$reviewState] ?? $reviewState;
@endphp
<div data-student-document-state="{{ $document->id }}" class="mt-2 space-y-1 text-xs">
    <p class="font-medium {{ $document->status === 'rejected' ? 'text-rose-700' : 'text-slate-600' }}">
        {{ $reviewLabel }}
    </p>
    @if($reviewState === \App\Models\SidangTaRegistrationDocument::PAYMENT_DEFERRED)
        <p class="text-amber-800">Setelah membayar, hubungi petugas SSC untuk konfirmasi pembayaran sebelum mengirim pendaftaran Yudisium.</p>
    @endif
    @if(filled($document->notes))
        <p class="whitespace-pre-line break-words text-rose-700">
            {{ $document->notes }}
        </p>
    @endif
</div>
