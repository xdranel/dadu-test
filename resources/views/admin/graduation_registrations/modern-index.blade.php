<x-app-layout>
    <x-slot name="header">Peninjauan Pendaftaran Yudisium</x-slot>
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h1 class="text-xl font-bold text-slate-800">Pendaftaran Yudisium</h1><p class="text-sm text-slate-500">Tinjau kelengkapan dokumen dan putuskan pengajuan.</p></div>
        </div>
        @foreach($periods->filter(fn($period)=>$period->is_active || $period->is_revision_active) as $period)
            <section class="campus-card space-y-3 p-4"><div class="flex items-center justify-between gap-3"><h2 class="font-bold">{{ $period->name }}</h2><a class="btn btn-secondary" href="{{ route('admin.graduation-periods.index') }}">Kelola periode</a></div><div class="grid gap-3 md:grid-cols-2">
                @include('sidang_ta_registrations.partials.period-countdown',['scheduleEnabled'=>$period->is_active,'scheduleKind'=>'registration','scheduleTitle'=>'Pendaftaran Yudisium','scheduleOpen'=>$period->open_at,'scheduleClose'=>$period->close_at])
                @include('sidang_ta_registrations.partials.period-countdown',['scheduleEnabled'=>$period->is_revision_active,'scheduleKind'=>'revision','scheduleTitle'=>'Tanggal Verifikasi Berkas','scheduleOpen'=>$period->revision_open_at,'scheduleClose'=>$period->revision_close_at])
            </div></section>
        @endforeach
        @if($periods->isEmpty())<a class="btn btn-secondary" href="{{ route('admin.graduation-periods.index') }}">Kelola periode</a>@endif
        @if($errors->any())<div class="rounded-lg bg-rose-50 p-4 text-rose-800">{{ $errors->first() }}</div>@endif
        @if(session('success'))<div class="rounded-lg bg-emerald-50 p-4 text-emerald-800">{{ session('success') }}</div>@endif
        <form method="GET" action="{{ route('admin.graduation-registrations.index') }}" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 md:grid-cols-4">
            <label class="text-sm text-slate-600">Nama / NIM<input class="form-input mt-1 w-full" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari mahasiswa"></label>
            <label class="text-sm text-slate-600">Periode<select class="form-select mt-1 w-full" name="period"><option value="">Semua periode</option>
                @foreach($periods as $period)<option value="{{ $period->id }}" @selected((string) ($filters['period'] ?? '') === (string) $period->id)>{{ $period->name }}</option>@endforeach
                @foreach($legacyPeriods as $period)<option value="legacy:{{ $period }}" @selected(($filters['period'] ?? '') === 'legacy:'.$period)>{{ $period }} (historis)</option>@endforeach
            </select></label>
            <label class="text-sm text-slate-600">Status<select class="form-select mt-1 w-full" name="status"><option value="">Semua status</option>@foreach($statuses as $key => $label)<option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label class="text-sm text-slate-600">Program studi<select class="form-select mt-1 w-full" name="study_program"><option value="">Semua prodi</option>@foreach($studyPrograms as $program)<option value="{{ $program }}" @selected(($filters['study_program'] ?? '') === $program)>{{ $program }}</option>@endforeach</select></label>
            <label class="text-sm text-slate-600">Mengajukan predikat<select class="form-select mt-1 w-full" name="honors">@foreach(['all' => 'Semua', 'yes' => 'Ya', 'no' => 'Tidak'] as $key => $label)<option value="{{ $key }}" @selected(($filters['honors'] ?? 'all') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label class="text-sm text-slate-600">Kriteria prestasi<select class="form-select mt-1 w-full" name="criteria"><option value="">Semua kriteria</option>@foreach($criteria as $key => $label)<option value="{{ $key }}" @selected(($filters['criteria'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <div class="flex flex-wrap items-end gap-2 md:col-span-2"><button class="btn btn-primary">Terapkan filter</button><a class="btn btn-secondary" href="{{ route('admin.graduation-registrations.index') }}">Reset</a>
                @if($counts['total'] > 0)<a data-graduation-export class="btn btn-primary" href="{{ route('admin.graduation-registrations.export', $filters) }}">Ekspor Excel</a>@else<button data-graduation-export-empty type="button" class="btn btn-secondary" disabled>Tidak ada data untuk diekspor</button>@endif
            </div>
        </form>
        <div class="flex flex-wrap gap-3 text-sm"><span class="rounded-lg border bg-white px-3 py-2 font-semibold">Total {{ $counts['total'] }}</span>@foreach($statuses as $status => $label)<span class="rounded-lg border bg-white px-3 py-2">{{ $label }}: <strong>{{ $counts[$status] }}</strong></span>@endforeach</div>
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table class="min-w-full text-left text-sm"><thead class="bg-slate-50 text-slate-600"><tr><th class="px-4 py-3">Mahasiswa</th><th class="px-4 py-3">Periode / Prodi</th><th class="px-4 py-3">Predikat</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Dikirim</th><th class="px-4 py-3">Aksi</th></tr></thead>
                <tbody class="divide-y divide-slate-100">@forelse($registrations as $registration)<tr>
                    <td class="px-4 py-4"><strong>{{ $registration->student_name }}</strong><div class="text-slate-500">{{ $registration->student_number }}</div></td>
                    <td class="px-4 py-4">{{ $registration->graduation_period }}<div class="text-slate-500">{{ $registration->study_program ?? '-' }}</div>@if((int) $registration->requirements_version !== 2)<span class="text-xs text-amber-700">Pengajuan historis</span>@endif</td>
                    <td class="px-4 py-4">{{ $registration->honors_predicate_label }}<div class="text-slate-500">{{ $criteria[$registration->predicate_criteria] ?? $registration->predicate_criteria_label }}</div></td>
                    <td class="px-4 py-4"><span class="badge {{ $registration->status_badge }}">{{ $registration->status_label }}</span></td>
                    <td class="px-4 py-4">{{ $registration->submitted_at?->format('d M Y H:i') ?? '-' }}</td>
                    <td class="px-4 py-4"><a class="btn btn-secondary" href="{{ route('admin.graduation-registrations.show', $registration) }}">Tinjau</a></td>
                </tr>@empty<tr><td colspan="6" class="px-4 py-12 text-center text-slate-500">Tidak ada pengajuan yang cocok dengan filter.</td></tr>@endforelse</tbody>
            </table>
        </div>
        {{ $registrations->links() }}
    </div>
</x-app-layout>
