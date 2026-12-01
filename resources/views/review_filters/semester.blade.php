@php($semesters = \App\Models\AcademicPeriod::latestPeriod()->get())

<label class="campus-label">Semester Akademik
    <select name="academic_period" class="campus-select mt-1"
            onchange="this.form.elements.period.value = ''; this.form.elements.period_scope.value = ''; this.form.requestSubmit()">
        <option value="all" @selected(($filters['academic_period'] ?? '') === 'all')>Semua Semester</option>
        @foreach($semesters as $semester)
            <option value="{{ $semester->id }}" @selected(($filters['academic_period'] ?? '') === (string) $semester->id)>
                {{ $semester->label }}{{ $semester->is_active ? ' · Aktif' : '' }}
            </option>
        @endforeach
        <option value="unlinked" @selected(($filters['academic_period'] ?? '') === 'unlinked')>Belum Tertaut</option>
    </select>
</label>
<label class="campus-label">Cakupan Periode
    <select name="period_scope" class="campus-select mt-1">
        <option value="" hidden>Otomatis</option>
        <option value="current" @selected(($filters['period_scope'] ?? '') === 'current')>Sedang Berjalan</option>
        <option value="all" @selected(($filters['period_scope'] ?? '') === 'all')>Semua Periode</option>
        <option value="follow_up" @selected(($filters['period_scope'] ?? '') === 'follow_up')>Perlu Tindak Lanjut</option>
    </select>
</label>
