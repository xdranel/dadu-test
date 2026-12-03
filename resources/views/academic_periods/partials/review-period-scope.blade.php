@if($currentAcademicPeriod)
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm font-semibold text-slate-700">
            {{ $showPeriodHistory ? 'Riwayat semester' : 'Semester aktif · '.$currentAcademicPeriod->label }}
        </p>
        <a class="btn btn-secondary" href="{{ route($settingsRoute, $showPeriodHistory ? [] : ['history' => 1]) }}">
            {{ $showPeriodHistory ? 'Lihat semester aktif' : 'Lihat riwayat periode' }}
        </a>
    </div>
    @if(($unlinkedPeriodCount ?? 0) > 0)
        <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            {{ $unlinkedPeriodCount }} periode belum tertaut ke semester akademik.
            @unless($showPeriodHistory)
                Buka Lihat riwayat periode untuk menemukannya.
            @endunless
            Pilih semester asal pada periode tersebut lalu simpan agar pengajuannya muncul di filter semester.
        </p>
    @endif
@endif
