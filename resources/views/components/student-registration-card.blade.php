@props(['title', 'description', 'periods', 'upcoming' => null, 'closedPeriod' => null, 'indexUrl', 'isTa' => false,
    'canRegister' => false, 'canView' => true, 'hasApplication' => false])

<section {{ $attributes->class('flex h-full flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm transition-shadow hover:shadow-md') }}>
    <div class="relative flex h-24 shrink-0 items-center justify-center overflow-hidden bg-gradient-to-br from-[#DA2D3B] to-[#b91c2c]">
        <div class="absolute -left-4 -top-4 h-20 w-20 rounded-full bg-white/10"></div>
        <div class="absolute -bottom-6 -right-3 h-24 w-24 rounded-full bg-white/10"></div>
        <svg aria-hidden="true" class="relative h-10 w-10 text-white drop-shadow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            {{ $icon }}
        </svg>
    </div>
    <div class="flex flex-1 flex-col p-4">
        <h3 class="text-sm font-bold leading-snug text-slate-800">{{ $title }}</h3>
        <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $description }}</p>
        <div class="mt-3 space-y-2">
            @forelse($periods->isNotEmpty() ? $periods : collect([$upcoming ?? $closedPeriod])->filter() as $period)
                <div class="space-y-1 rounded-xl border border-slate-100 bg-slate-50 p-2.5"
                    @if($isTa) @if($periods->isNotEmpty()) data-ta-dashboard-period="{{ $period->id }}" @elseif($upcoming) data-ta-dashboard-upcoming="{{ $period->id }}" @else data-ta-dashboard-empty @endif @endif>
                    <p class="flex items-start gap-1.5 text-xs font-medium text-slate-600">
                        <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-[#DA2D3B]"></span>
                        <span>{{ $periods->isNotEmpty() ? 'Periode Terbuka' : ($upcoming ? 'Periode Mendatang' : 'Periode Ditutup') }}:
                            <strong class="font-semibold text-[#DA2D3B]">{{ $period->name }}</strong>
                        </span>
                    </p>
                    <p class="pl-3 text-[11px] text-slate-500">
                        <time @if($isTa) data-ta-open-at @endif datetime="{{ $period->open_at->toIso8601String() }}">{{ $period->open_at->locale('id')->translatedFormat('d M Y') }}</time>
                        s.d. <time @if($isTa) data-ta-close-at @endif datetime="{{ $period->close_at->toIso8601String() }}">{{ $period->close_at->locale('id')->translatedFormat('d M Y') }}</time>
                    </p>
                </div>
            @empty
                <p @if($isTa) data-ta-dashboard-empty @endif class="rounded-xl border border-slate-100 bg-slate-50 p-2.5 text-xs text-slate-500">Periode Ditutup</p>
            @endforelse
        </div>
        <div class="mt-auto pt-3">
            @if($periods->isNotEmpty() && $hasApplication)
                @if($canView)
                    <a @if($isTa) data-ta-dashboard-link @endif class="btn btn-secondary w-full justify-center rounded-xl py-2 text-xs font-medium" href="{{ $indexUrl }}">Lihat pengajuan</a>
                @else
                    <button type="button" disabled class="btn btn-secondary w-full cursor-not-allowed justify-center rounded-xl py-2 text-xs opacity-70">Pendaftaran tidak tersedia</button>
                @endif
            @elseif($periods->isNotEmpty() && $canRegister)
                <a @if($isTa) data-ta-dashboard-link @endif href="{{ $indexUrl }}" class="btn btn-primary w-full justify-center rounded-xl py-2 text-xs font-bold shadow-sm hover:shadow-md">Daftar Sekarang</a>
            @elseif($periods->isNotEmpty())
                <a @if($isTa) data-ta-dashboard-link @endif href="{{ $indexUrl }}" class="btn btn-secondary w-full justify-center rounded-xl py-2 text-xs font-medium">Lihat pendaftaran</a>
            @else
                <button type="button" disabled class="btn btn-secondary w-full cursor-not-allowed justify-center rounded-xl py-2 text-xs opacity-70">{{ $upcoming ? 'Akan Datang' : 'Pendaftaran Ditutup' }}</button>
            @endif
        </div>
    </div>
</section>
