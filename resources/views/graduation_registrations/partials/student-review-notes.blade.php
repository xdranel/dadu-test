@if(filled($registration->review_notes))
    @php($waitingForReview = $registration->status === 'submitted')
    <section data-yudisium-review-notes @class([
        'rounded-xl border p-4',
        'border-slate-200 bg-slate-50 text-slate-800' => $waitingForReview,
        'border-amber-200 bg-amber-50 text-amber-900' => !$waitingForReview,
    ])>
        <h2 class="text-sm font-bold">Catatan petugas</h2>
        <p class="mt-1 whitespace-pre-line break-words text-sm leading-relaxed">{{ $registration->review_notes }}</p>
    </section>
@endif
