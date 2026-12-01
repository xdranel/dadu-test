@if($currentAcademicPeriod)
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm font-semibold text-slate-700">
            {{ $showPeriodHistory ? 'Riwayat semester' : 'Semester aktif · '.$currentAcademicPeriod->label }}
        </p>
        <a class="btn btn-secondary" href="{{ route($settingsRoute, $showPeriodHistory ? [] : ['history' => 1]) }}">
            {{ $showPeriodHistory ? 'Lihat semester aktif' : 'Lihat riwayat periode' }}
        </a>
    </div>
@endif
