<div class="space-y-3">
    <p class="text-sm text-slate-600">Batas persetujuan plagiasi buku TA dan artikel ilmiah masing-masing {{ $requirements::MAX_PLAGIARISM }}%.</p>
    <div class="grid items-start gap-4 lg:grid-cols-2">
        @foreach(array_intersect_key($requirements::fields(2), array_flip($plagiarismFields)) as $field => [$label])
            @php
                $plagiarismForm = old('_review_form') === $field;
                $correctedValue = $plagiarismForm ? old($field) : $registration->{$field};
                $correctionReason = $plagiarismForm ? old('reason') : null;
            @endphp
            <section class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                <h4 class="text-sm font-bold text-slate-800">{{ $label }}</h4>
                <dl class="grid gap-3 text-xs sm:grid-cols-2">
                    @foreach(['Dikirim mahasiswa' => $payload[$field] ?? null, 'Hasil pemeriksaan' => $registration->{$field}] as $valueLabel => $value)
                        <div>
                            <dt class="text-slate-500">{{ $valueLabel }}</dt>
                            <dd class="mt-1 font-semibold {{ $value > $requirements::MAX_PLAGIARISM ? 'text-rose-700' : 'text-slate-800' }}">
                                {{ $value === null ? 'Belum tersedia' : $value.'%' }}
                            </dd>
                        </div>
                    @endforeach
                </dl>
                @if($reviewable)
                    <form method="POST" action="{{ route('admin.graduation-registrations.plagiarism', $registration) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="_review_form" value="{{ $field }}">
                        <input type="hidden" name="version" value="{{ $registration->lock_version }}">
                        <label class="campus-label">Koreksi hasil pemeriksaan (%)
                            <input class="campus-input mt-1" type="number" name="{{ $field }}" min="0" max="100" step="0.01"
                                   value="{{ is_scalar($correctedValue) ? $correctedValue : '' }}" required>
                        </label>
                        <label class="campus-label">Alasan koreksi
                            <textarea class="campus-input mt-1" name="reason" maxlength="2000" rows="2" required>{{ is_string($correctionReason) ? $correctionReason : '' }}</textarea>
                        </label>
                        <button class="btn btn-secondary">Simpan koreksi {{ $field === 'book_plagiarism_percent' ? 'buku TA' : 'artikel ilmiah' }}</button>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
</div>
