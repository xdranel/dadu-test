@if($reviewable && ($requiredDocument ?? in_array($document->document_type, $requiredTypes, true)))
    @php
        $versionField = $documentReviewVersionField ?? 'registration_version';
        $oldForm = old('_review_form') === ('document:'.$document->id);
        $rawNotes = $oldForm ? old('notes') : $document->notes;
        $notesValue = is_string($rawNotes) ? $rawNotes : '';
        $rawVersion = $oldForm ? old($versionField) : $registration->lock_version;
        $versionValue = is_scalar($rawVersion) ? (string) $rawVersion : '';
    @endphp
    <form data-doc-review-form="{{ $document->id }}" method="POST" novalidate
          action="{{ $documentReviewUrl ?? route('admin.sidang-ta-registrations.documents.review', ['sidang_ta_registration' => $registration, 'document' => $document]) }}"
          class="w-full space-y-3 border-t border-slate-100 pt-3">
        @csrf
        <input type="hidden" name="_review_form" value="document:{{ $document->id }}">
        <input type="hidden" name="{{ $versionField }}" value="{{ $versionValue }}">
        <label class="block text-xs font-semibold text-slate-600" for="document-notes-{{ $document->id }}">
            {{ $documentReviewNotesLabel ?? 'Catatan dokumen (wajib jika meminta perbaikan)' }}
        </label>
        <textarea id="document-notes-{{ $document->id }}" name="notes" maxlength="{{ $documentReviewNotesLimit ?? 2000 }}" class="campus-input min-h-20">{{ $notesValue }}</textarea>
        @if($oldForm && $errors->has('notes'))
            <p role="alert" class="text-xs text-rose-700">
                {{ $errors->first('notes') }}
            </p>
        @endif
        <div class="flex flex-wrap justify-end gap-2">
            <button data-doc-reject type="submit" name="status" value="rejected" class="btn btn-secondary">
                Minta perbaikan
            </button>
            @if(($allowPaymentDeferral ?? false))
                <button data-doc-defer-payment type="submit" name="status" value="payment_deferred"
                        @disabled(!$available || $document->reviewStatus() === \App\Models\SidangTaRegistrationDocument::PAYMENT_DEFERRED)
                        class="btn border border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100 disabled:cursor-not-allowed disabled:opacity-50">
                    Pending
                </button>
            @endif
            <button data-doc-verify type="submit" name="status" value="verified"
                    @disabled(!$available || $document->status === 'verified' || !($canVerifyDocument ?? true))
                    class="btn btn-success disabled:cursor-not-allowed disabled:opacity-50">
                Verifikasi
            </button>
        </div>
    </form>
@endif
