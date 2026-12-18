<label class="campus-label">
    {{ $fields['assessment'][0] }}
    <select class="campus-input mt-1" name="assessment" x-model="assessment" required>
        <option value="">Pilih jenis asesmen</option>
        @foreach ($fields['assessment'][1] as $option)
            <option value="{{ $option }}" @selected(old('assessment', $values['assessment'] ?? '') === $option)>{{ $option }}</option>
        @endforeach
    </select>
</label>
<div class="grid gap-4 sm:grid-cols-2" x-show="String(assessment).toUpperCase() !== @js($noAssessment)">
    @foreach (\Illuminate\Support\Arr::except($fields, ['assessment']) as $field => [$label, $choices])
        <label class="campus-label">
            {{ $label }}
            <select class="campus-input mt-1" name="{{ $field }}" :required="String(assessment).toUpperCase() !== @js($noAssessment)"
                    :disabled="String(assessment).toUpperCase() === @js($noAssessment)" @if ($field === 'timing') x-model="timing" @endif>
                <option value="">Pilih {{ mb_strtolower($label) }}</option>
                @foreach ($choices as $option)
                    <option value="{{ $option }}" @selected(old($field, $values[$field] ?? '') === $option)>{{ $option }}</option>
                @endforeach
            </select>
        </label>
    @endforeach

    <label class="campus-label" x-show="String(timing).toUpperCase() === @js(strtoupper($simultaneous))">
        Tanggal Ujian Serentak se-TUNC
        <input type="date" name="proposed_date" class="campus-input mt-1"
               min="{{ $period->exam_starts_at->toDateString() }}" max="{{ $period->exam_ends_at->toDateString() }}"
               value="{{ old('proposed_date', substr((string) ($values['proposed_date'] ?? ''), 0, 10)) }}"
               :required="String(assessment).toUpperCase() !== @js($noAssessment) && String(timing).toUpperCase() === @js(strtoupper($simultaneous))"
               :disabled="String(assessment).toUpperCase() === @js($noAssessment) || String(timing).toUpperCase() !== @js(strtoupper($simultaneous))">
    </label>
    @foreach (['question_url' => 'URL Soal Ujian', 'answer_url' => 'URL Lembar Jawaban Custom'] as $field => $label)
        <label class="campus-label">
            {{ $label }}
            <input class="campus-input mt-1" type="url" name="{{ $field }}" maxlength="2048"
                   value="{{ old($field, $values[$field] ?? '') }}">
            <span class="mt-1 block text-xs normal-case text-slate-500">Gunakan tautan Google Drive dengan akses lihat saja.</span>
        </label>
    @endforeach
    <label class="campus-label sm:col-span-2">
        Aturan Ujian
        <textarea name="rules" class="campus-input mt-1" rows="3" maxlength="2000">{{ old('rules', $values['rules'] ?? '') }}</textarea>
    </label>
</div>
