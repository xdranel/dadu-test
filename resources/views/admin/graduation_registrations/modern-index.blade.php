<x-app-layout>
    <x-slot name="header">Review Yudisium</x-slot>

    @php
        $selectedPeriod = $filters['period'] ?? null;
        $isArchived = fn ($period) => $currentAcademicPeriod && (int) $period->academic_period_id !== $currentAcademicPeriod->id;
        $scheduleAvailable = fn ($period) => !$isArchived($period) && (!$period->isClosed() || ($period->is_revision_active && !$period->revisionHasExpired()));
        $periodCards = $selectedPeriod === null
            ? $periods->filter($scheduleAvailable)
            : $periods->filter(fn ($period) => ctype_digit($selectedPeriod) && (int) $selectedPeriod === $period->id);
        $legacyName = $selectedPeriod !== null && !ctype_digit($selectedPeriod)
            ? \Illuminate\Support\Str::after($selectedPeriod, 'legacy:')
            : null;
        $isLegacyPeriod = $legacyName !== null && $legacyPeriods->containsStrict($legacyName);
    @endphp

    <div data-graduation-review-hub class="space-y-5">
        @if(session('success'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</div>
        @endif

        <section data-graduation-period-card class="campus-card space-y-3 p-4">
            <h2 class="text-sm font-bold text-slate-800">{{ $selectedPeriod === null ? 'Periode aktif' : 'Periode terpilih' }}</h2>
            @if($canReview)
                <a class="btn btn-secondary capitalize" href="{{ route('admin.graduation-periods.index') }}">Kelola periode</a>
            @endif
            @forelse($periodCards as $period)
                @php
                    $scheduleArchived = $isArchived($period);
                @endphp
                <details data-graduation-period-banner="{{ $period->id }}" class="group rounded-xl border border-slate-200 p-4" @if($scheduleAvailable($period)) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-bold text-slate-800 [&::-webkit-details-marker]:hidden">
                        <span>{{ $period->name }}</span>
                        <svg aria-hidden="true" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/></svg>
                    </summary>
                    <div class="mt-4 grid gap-3 md:grid-cols-2">
                        @include('sidang_ta_registrations.partials.period-countdown', [
                            'scheduleEnabled' => $period->is_active, 'scheduleKind' => 'registration',
                            'scheduleTitle' => 'Pendaftaran Yudisium', 'scheduleOpen' => $period->open_at, 'scheduleClose' => $period->close_at,
                        ])
                        @include('sidang_ta_registrations.partials.period-countdown', [
                            'scheduleEnabled' => $period->is_revision_active, 'scheduleKind' => 'revision',
                            'scheduleTitle' => 'Tanggal Verifikasi Berkas', 'scheduleOpen' => $period->revision_open_at, 'scheduleClose' => $period->revision_close_at,
                        ])
                    </div>
                </details>
            @empty
                <p class="rounded-xl border border-dashed border-slate-300 p-4 text-sm text-slate-500">
                    @if($isLegacyPeriod)
                        {{ $legacyName }} (historis) · Jadwal tidak tersedia.
                    @elseif($selectedPeriod !== null)
                        Periode terpilih tidak tersedia.
                    @else
                        Belum ada periode aktif. Riwayat pengajuan tetap dapat ditinjau.
                    @endif
                </p>
            @endforelse
        </section>

        <form method="GET" action="{{ route('admin.graduation-registrations.index') }}" class="filter-card grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            @if($canReview)
                @include('review_filters.semester', ['filters' => $filters])
            @endif
            <label class="campus-label">Nama atau NIM
                <input class="campus-input mt-1" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama atau NIM">
            </label>
            <label class="campus-label">Periode
                <select class="campus-select mt-1" name="period">
                    <option value="">Semua periode</option>
                    @foreach($periods as $period)
                        <option value="{{ $period->id }}" @selected($periodCards->contains($period) && $selectedPeriod !== null)>{{ $period->name }}</option>
                    @endforeach
                    @foreach($legacyPeriods as $period)
                        <option value="legacy:{{ $period }}" @selected($isLegacyPeriod && $legacyName === $period)>{{ $period }} (historis)</option>
                    @endforeach
                </select>
            </label>
            <label class="campus-label">Status
                <select class="campus-select mt-1" name="status">
                    <option value="">Semua status</option>
                    @foreach($statuses as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @if($canReview)
                <label class="campus-label">Program Studi
                    <select class="campus-select mt-1" name="study_program">
                        <option value="">Semua prodi</option>
                        @foreach($studyPrograms as $program)
                            <option value="{{ $program }}" @selected(($filters['study_program'] ?? '') === $program)>{{ $program }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label class="campus-label">Mengajukan predikat
                <select class="campus-select mt-1" name="honors">
                    @foreach(['all' => 'Semua', 'yes' => 'Ya', 'no' => 'Tidak'] as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['honors'] ?? 'all') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="campus-label">Kriteria prestasi
                <select class="campus-select mt-1" name="criteria">
                    <option value="">Semua kriteria</option>
                    @foreach($criteria as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['criteria'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="col-span-full flex flex-wrap items-center gap-2">
                <button type="submit" class="btn btn-primary">Terapkan</button>
                <a class="btn btn-secondary" href="{{ route('admin.graduation-registrations.index') }}">Reset</a>
                @if($canReview && $counts['total'] > 0)
                    <a data-graduation-export class="btn btn-success" href="{{ route('admin.graduation-registrations.export', $filters) }}">
                        <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-width="1.7" stroke-linejoin="round" d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zm0 0v6h6M8 12l5 6m0-6l-5 6"/></svg>
                        Export Excel
                    </a>
                @elseif($canReview)
                    <button data-graduation-export-empty type="button" class="btn btn-success cursor-not-allowed opacity-50" title="Tidak ada data untuk diekspor" disabled>Export Excel</button>
                @endif
            </div>
        </form>

        <x-review-counts :labels="['total' => 'Total'] + $statuses" :counts="$counts" count-attribute="data-graduation-count" />

        <section class="campus-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Mahasiswa</th>
                            <th scope="col" class="px-4 py-3">Periode / Prodi</th>
                            <th scope="col" class="px-4 py-3">Predikat</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="px-4 py-3">Dikirim</th>
                            <th scope="col" class="px-4 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($registrations as $registration)
                            <tr>
                                <td class="px-4 py-4">
                                    <strong>{{ $registration->student_name }}</strong>
                                    <div class="text-slate-500">{{ $registration->student_number }}</div>
                                </td>
                                <td class="px-4 py-4">
                                    {{ $registration->graduation_period }}
                                    <div class="text-slate-500">{{ $registration->study_program ?? '-' }}</div>
                                    @if((int) $registration->requirements_version !== 2)
                                        <span class="text-xs text-amber-700">Pengajuan historis</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4">
                                    {{ $registration->honors_predicate_label }}
                                    <div class="text-slate-500">{{ $criteria[$registration->predicate_criteria] ?? $registration->predicate_criteria_label }}</div>
                                </td>
                                <td class="px-4 py-4"><span class="badge {{ $registration->status_badge }}">{{ $registration->status_label }}</span></td>
                                <td class="px-4 py-4">{{ $registration->submitted_at?->format('d M Y H:i') ?? '-' }}</td>
                                <td class="px-4 py-4"><a class="btn btn-secondary" href="{{ route('admin.graduation-registrations.show', $registration) }}"><x-action-icon /> Tinjau</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-12 text-center text-sm text-slate-500">
                                    {{ $hasUserFilters ? 'Tidak ada pengajuan yang cocok dengan filter.' : 'Belum ada pengajuan Yudisium.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($registrations->hasPages())
                <div class="border-t border-slate-100 p-4">{{ $registrations->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
