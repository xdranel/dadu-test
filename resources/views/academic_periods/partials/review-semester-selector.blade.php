<label class="campus-label md:col-span-2">
    Semester Akademik
    <select name="academic_period_id" class="campus-select mt-1" @required($academicPeriods->isNotEmpty())>
        <option value="">{{ ($required ?? false) ? 'Pilih semester' : 'Belum tertaut' }}</option>
        @foreach($academicPeriods as $academicPeriod)
            <option value="{{ $academicPeriod->id }}" @selected((string) $selectedSemester === (string) $academicPeriod->id)>
                {{ $academicPeriod->label }} · {{ $academicPeriod->semester_label }} {{ $academicPeriod->year }}
            </option>
        @endforeach
    </select>
    @if($academicPeriods->isEmpty())
        <span class="mt-1 block text-xs font-normal normal-case text-slate-500">Daftarkan semester di Pengaturan Periode Akademik KRS agar periode ini dapat ditautkan.</span>
    @endif
</label>
