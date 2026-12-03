@if($reviewable)
    <form method="POST" action="{{ route('admin.graduation-registrations.review', $registration) }}" class="campus-card space-y-4 p-5">
        @csrf
        <input type="hidden" name="_review_form" value="decision">
        <input type="hidden" name="version" value="{{ $registration->lock_version }}">
        <h2 class="font-bold text-slate-800">Keputusan petugas</h2>
        @if($revisionBlockers !== [])
            <div role="status" class="rounded-xl bg-amber-50 p-3 text-xs text-amber-900">
                <p class="font-semibold">{{ isset($revisionBlockers['status']) ? 'Perbarui jadwal Verifikasi Berkas sebelum meminta revisi.' : 'Selesaikan pemeriksaan dokumen sebelum meminta revisi.' }}</p>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    @foreach($revisionBlockers as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            </div>
        @endif
        @if($approvalBlockers !== [])
            <div role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                <p class="font-semibold">Setujui tersedia setelah seluruh dokumen wajib terverifikasi dan hasil plagiasi memenuhi batas.</p>
                <ul class="mt-2 list-inside list-disc space-y-1">
                    @foreach($approvalBlockers as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            </div>
        @endif
        @php
            $decisionForm = old('_review_form') === 'decision';
            $decisionNotes = $decisionForm ? old('review_notes') : $registration->review_notes;
        @endphp
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="campus-label">Status bebas sanksi
                <select name="is_free_of_sanction" class="campus-select mt-1">
                    <option value="0">Belum dikonfirmasi</option>
                    <option value="1" @selected($decisionForm && old('is_free_of_sanction') === '1')>Mahasiswa bebas sanksi</option>
                </select>
            </label>
            @if(($payload['honors_predicate'] ?? 'none') !== 'none')
                <label class="campus-label">Pemeriksaan persyaratan predikat
                    <select name="cumlaude_verified_by_admin" class="campus-select mt-1">
                        <option value="0">Belum dikonfirmasi</option>
                        <option value="1" @selected($decisionForm && old('cumlaude_verified_by_admin') === '1')>Persyaratan predikat telah diperiksa dan sesuai</option>
                    </select>
                </label>
            @endif
        </div>
        <label class="campus-label">Catatan untuk mahasiswa (wajib untuk revisi atau penolakan)
            <textarea name="review_notes" maxlength="2000" class="campus-input min-h-24">{{ is_string($decisionNotes) ? $decisionNotes : '' }}</textarea>
        </label>
        <div class="flex flex-wrap justify-end gap-2">
            @if(isset($revisionBlockers['status']))
                <a class="btn btn-secondary" href="{{ route('admin.graduation-periods.index') }}">Kelola Periode</a>
            @endif
            <button class="btn btn-secondary disabled:cursor-not-allowed disabled:opacity-50" type="submit"
                    name="status" value="needs_review" @disabled($revisionBlockers !== [])><x-action-icon name="edit" /> Minta Revisi</button>
            <button class="btn btn-secondary" type="submit" name="status" value="rejected"><x-action-icon name="x" /> Tolak</button>
            <button class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50" type="submit"
                    name="status" value="approved" @disabled($approvalBlockers !== [])><x-action-icon name="check" /> Setujui</button>
        </div>
    </form>
@elseif($canReview && in_array($registration->status, ['approved', 'rejected'], true))
    @php($returningApproval = $registration->status === 'approved')
    <section class="campus-card space-y-4 p-5">
        <h2 class="font-bold text-slate-800">Keputusan petugas</h2>
        @if($reviewWindowBlocker)
            <p role="status" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">{{ $reviewWindowBlocker }}</p>
        @endif
        <div class="flex flex-wrap justify-end gap-2">
            @if($reviewWindowBlocker)
                <a class="btn btn-secondary" href="{{ route('admin.graduation-periods.index') }}">Kelola Periode</a>
            @endif
            <button type="button" @disabled($reviewWindowBlocker !== null)
                    x-on:click="$dispatch('open-modal', 'return-graduation-to-review')"
                    class="btn btn-secondary disabled:cursor-not-allowed disabled:opacity-50">
                <x-action-icon name="reset" /> {{ $returningApproval ? 'Batalkan Persetujuan' : 'Buka Kembali Pengajuan' }}
            </button>
        </div>
    </section>
    @unless($reviewWindowBlocker)
        <x-modal name="return-graduation-to-review" maxWidth="md" focusable>
            <div role="dialog" aria-modal="true" aria-labelledby="return-graduation-to-review-title">
                <form method="POST"
                      action="{{ route($returningApproval ? 'admin.graduation-registrations.cancel-approval' : 'admin.graduation-registrations.reopen', $registration) }}"
                      class="space-y-4 p-6">
                    @csrf
                    <input type="hidden" name="version" value="{{ $registration->lock_version }}">
                    <h3 id="return-graduation-to-review-title" class="text-lg font-bold text-slate-800">
                        {{ $returningApproval ? 'Batalkan persetujuan?' : 'Buka kembali pengajuan?' }}
                    </h3>
                    <p class="text-sm text-slate-600">Pengajuan kembali menunggu peninjauan. Dokumen dan status verifikasinya tetap tersimpan.</p>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" x-on:click="$dispatch('close-modal', 'return-graduation-to-review')" class="btn btn-secondary">Kembali</button>
                        <button type="submit" class="btn btn-primary">
                            {{ $returningApproval ? 'Ya, batalkan persetujuan' : 'Ya, buka kembali' }}
                        </button>
                    </div>
                </form>
            </div>
        </x-modal>
    @endunless
@endif
