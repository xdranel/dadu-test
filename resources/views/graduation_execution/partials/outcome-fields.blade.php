<label class="campus-label">Hasil Yudisium
    <select name="result" class="campus-select mt-1" x-model="result" required>
        <option value="">{{ $resultPlaceholder ?? 'Pilih hasil' }}</option>
        @foreach($resultLabels as $value => $label)
            <option value="{{ $value }}" @selected(old('result', $selectedResult ?? '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label class="campus-label" x-show="result === 'pending'" x-cloak>
    Alasan pending
    <select name="pending_reason" class="campus-select mt-1" :disabled="result !== 'pending'" :required="result === 'pending'">
        <option value="">Pilih alasan</option>
        @foreach($pendingLabels as $value => $label)
            <option value="{{ $value }}" @selected(old('pending_reason', $selectedPendingReason ?? '') === $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
