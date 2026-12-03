@php($semesters = \App\Models\AcademicPeriod::latestPeriod()->get())
<div class="col-span-full grid items-end gap-3 border-b border-slate-200 pb-3 sm:grid-cols-2">
    <label class="campus-label">Semester Akademik
        <select name="academic_period" class="campus-select mt-1"
                onchange="this.form.elements.period.value = ''; this.form.querySelectorAll('[name=period_scope]').forEach(field => field.disabled = true); this.form.requestSubmit()">
            <option value="all" @selected(($filters['academic_period'] ?? '') === 'all')>Semua Semester</option>
            @foreach($semesters as $semester)
                <option value="{{ $semester->id }}" @selected(($filters['academic_period'] ?? '') === (string) $semester->id)>
                    {{ $semester->label }}{{ $semester->is_active ? ' · Aktif' : '' }}
                </option>
            @endforeach
            <option value="unlinked" @selected(($filters['academic_period'] ?? '') === 'unlinked')>Belum Tertaut</option>
        </select>
    </label>
    <fieldset>
        <legend class="campus-label">Cakupan Periode</legend>
        <label class="mt-1 flex min-h-10 items-center gap-2 text-sm text-slate-700">
            <input type="hidden" name="period_scope" value="all">
            <input type="checkbox" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500" name="period_scope"
                   value="current" data-current-period-scope @checked(($filters['period_scope'] ?? '') === 'current')
                   onchange="if (this.checked) this.form.elements.period.value = ''">
            Sedang berjalan
        </label>
    </fieldset>
</div>
