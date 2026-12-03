<x-app-layout><x-slot name="header">Review Pelaksanaan Sidang TA</x-slot>
<div class="space-y-5">
@include('sidang_ta_execution.partials.notices')
@if($canReview && auth()->user()->can('sidang_ta_period_read'))
    <section class="campus-card space-y-3 p-5">
        <h2 class="font-bold">Pelaksanaan Sidang TA</h2>
        <p class="text-sm text-slate-500">Atur periode, hari dan jam pencarian ruang sidang.</p>
        <a class="btn btn-secondary" href="{{ route('admin.sidang-ta-execution.settings') }}">
            <x-action-icon name="edit" /> Kelola Pelaksanaan
        </a>
    </section>
@endif
@php
    $statusLabels = \App\Services\SidangTaExecutionQuery::STATUSES;
@endphp
<form data-execution-filters method="GET" action="{{ route('admin.sidang-ta-execution.index') }}"
      class="filter-card grid gap-3 md:grid-cols-2 {{ $canReview ? 'xl:grid-cols-4' : 'lg:grid-cols-3' }}">
    @if($canReview)
        @include('review_filters.semester')
    @endif
    <label class="campus-label">Nama atau NIM
        <input name="search" class="campus-input mt-1" value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama atau NIM">
    </label>
    <label class="campus-label">Periode
        <select name="period" class="campus-select mt-1" onchange="const scope = this.form.querySelector('[data-current-period-scope]'); if (scope && this.value) scope.checked = false;">
            @if(($filters['period_scope'] ?? null) === 'current')
                <option value="" disabled hidden selected>Pilih periode</option>
            @endif
            <option value="all">Semua periode</option>
            @foreach($reviewPeriods as $period)
                <option value="{{ $period->getRouteKey() }}" @selected(($filters['period'] ?? null) === $period->getRouteKey())>{{ $period->name }}</option>
            @endforeach
        </select>
    </label>
    <label class="campus-label">Status
        <select name="status" class="campus-select mt-1">
            <option value="">Semua status</option>
            @foreach($statusLabels as $key => $label)
                <option value="{{ $key }}" @selected(($filters['status'] ?? null) === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    @if($canReview)
        <label class="campus-label">Program Studi
            <select name="study_program" class="campus-select mt-1">
                <option value="">Semua prodi</option>
                @foreach($studyPrograms as $program)
                    <option value="{{ $program }}" @selected(($filters['study_program'] ?? null) === $program)>{{ $program }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <div class="col-span-full flex flex-wrap items-center gap-2">
        <button type="submit" class="btn btn-primary"><x-action-icon name="search" /> Terapkan</button>
        <a class="btn btn-secondary" href="{{ route('admin.sidang-ta-execution.index') }}"><x-action-icon name="reset" /> Reset</a>
        @if($canReview)
            <a class="btn btn-success" href="{{ route('admin.sidang-ta-execution.export', $filters) }}">
                <x-action-icon name="download" />
                Export Excel
            </a>
        @endif
    </div>
</form>
<x-review-counts :labels="['total' => 'Total'] + $statusLabels" :counts="$counts" count-attribute="data-execution-count" />

@if($canReview)
    <details class="campus-card p-5">
        <summary class="cursor-pointer font-bold">Impor plotting</summary>
        <form method="POST" enctype="multipart/form-data" action="{{ route('admin.sidang-ta-execution.import') }}"
              class="mt-4 grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
            @csrf
            <label class="campus-label !mb-0">Periode <span class="text-rose-600">*</span>
                <select name="period" required class="campus-select mt-1">
                    <option value="">Pilih periode</option>
                    @foreach($periods as $period)
                        <option value="{{ $period->getRouteKey() }}" @selected(($filters['period'] ?? null) === $period->getRouteKey())>{{ $period->name }}</option>
                    @endforeach
                </select>
            </label>
            <label for="plotting-file" class="campus-label !mb-0 min-w-0">File Excel <span class="text-rose-600">*</span>
                <input id="plotting-file" type="file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                       required class="campus-input mt-1 block min-w-0 !py-1 file:mr-2 file:rounded file:border-0 file:bg-slate-100 file:px-2 file:py-1 file:text-slate-700">
            </label>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary"><x-action-icon name="upload" /> Impor plotting</button>
                <a class="btn btn-secondary" href="{{ route('admin.sidang-ta-execution.template') }}">
                    <x-action-icon name="download" /> Unduh Template
                </a>
            </div>
            <p class="text-xs text-slate-600 sm:col-span-full">Gunakan tanggal dd/mm/yyyy. Tipe TA yang kosong dianggap Individu. Jika kode ruang kosong, sistem langsung menetapkan kelas yang tersedia pada jam di Excel. LAB yang dicantumkan tetap diperiksa terhadap peminjaman di DADU.</p>
        </form>
    </details>
@endif
@if($result=session('import_result'))<section class="campus-card space-y-3 p-5"><h2 class="font-bold">Hasil impor</h2><p class="text-sm">Diproses: {{ count($result['processed']) }} · Dilewati: {{ count($result['skipped']) }} · Perlu diperiksa: {{ count($result['errors']) }}</p>@foreach(['skipped','errors'] as $type)@foreach($result[$type] as $entry)<p class="text-sm text-slate-600">Baris {{ $entry['row']??'—' }} · NIM {{ $entry['student_number']??$entry['nim']??'—' }} · {{ $entry['message']??$entry['reason']??'' }}</p>@endforeach @endforeach</section>@endif
@php
    $outcomes = app(\App\Services\SidangTaExecutionOutcomeService::class);
    $selectable = $canReview
        ? $registrations->getCollection()->filter(fn ($registration) => $outcomes->canRecord($registration, $registration->roomSchedule))->modelKeys()
        : [];
@endphp
<section class="campus-card overflow-hidden"
    @if($selectable !== [])
        x-data="{
            participants() {
                return Array.from(this.$root.querySelectorAll('[data-execution-participant]'));
            },
            selectAll(checked) {
                this.participants().forEach((participant) => participant.checked = checked);
                this.syncSelection();
            },
            syncSelection() {
                const participants = this.participants();
                const checkedCount = participants.filter((participant) => participant.checked).length;
                this.$refs.selectAll.checked = checkedCount === participants.length;
                this.$refs.selectAll.indeterminate = checkedCount > 0 && checkedCount < participants.length;
            }
        }"
        x-init="syncSelection()"
    @endif>
    @if($selectable !== [])
        <form id="execution-bulk-outcomes" method="POST" action="{{ route('admin.sidang-ta-execution.bulk-outcome') }}"
              class="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
            @csrf
            <button class="btn btn-success" type="submit" name="status" value="passed">
                <x-action-icon name="check" />
                Lulus terpilih
            </button>
            <button class="btn bg-rose-600 text-white hover:bg-rose-700" type="submit" name="status" value="failed">
                <x-action-icon name="x" />
                Gagal terpilih
            </button>
        </form>
    @endif
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    @foreach(['Mahasiswa', 'Program Studi', 'Periode', 'Ruangan', 'Hasil Sidang'] as $label)
                        <th class="p-4" scope="col">{{ $label }}</th>
                    @endforeach
                    @if($selectable !== [])
                        <th class="p-4 text-center" scope="col">
                            <label class="inline-flex cursor-pointer items-center gap-2 whitespace-nowrap"
                                   title="Pilih semua peserta pada halaman ini">
                                <input type="checkbox" x-ref="selectAll" x-on:change="selectAll($event.target.checked)"
                                       aria-label="Pilih semua peserta pada halaman ini"
                                       class="h-4 w-4 cursor-pointer accent-[#DA2D3B]">
                                Pilih semua
                            </label>
                        </th>
                    @endif
                    <th class="p-4" scope="col">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($registrations as $registration)
                    @php
                        $info = $information[$registration->id];
                        $context = $registration->roomSchedule;
                        $room = $context?->booking?->status === 'approved' && in_array($context->state, ['confirmed', 'completed'], true)
                            ? $context->booking->room?->room_code : null;
                    @endphp
                    <tr class="border-t border-slate-100">
                        <td class="p-4"><p class="font-semibold">{{ $registration->student_name }}</p><p class="text-slate-500">{{ $registration->student_number }}</p></td>
                        <td class="p-4">{{ $registration->study_program }}</td>
                        <td class="p-4">{{ $registration->period?->name }}</td>
                        <td class="p-4">{{ $room ?? '—' }}</td>
                        <td class="p-4">@include('sidang_ta_execution.partials.result', ['showIcon' => true, 'showCurrentStatus' => true])</td>
                        @if($selectable !== [])
                            <td class="p-4 text-center">
                                @if(in_array($registration->id, $selectable, true))
                                    <input type="checkbox" form="execution-bulk-outcomes" name="participants[{{ $registration->getRouteKey() }}]"
                                           value="{{ $context->lock_version }}" aria-label="Pilih {{ $registration->student_name }}"
                                           data-execution-participant x-on:change="syncSelection()"
                                           class="h-4 w-4 cursor-pointer accent-[#DA2D3B]">
                                @endif
                            </td>
                        @endif
                        <td class="p-4">
                            <a class="btn btn-secondary" href="{{ route('admin.sidang-ta-execution.show', $registration) }}">
                                <x-action-icon name="eye" /> Tinjau
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-12 text-center text-sm text-slate-500">
                            {{ $hasUserFilters ? 'Tidak ada peserta yang cocok dengan filter.' : 'Belum ada peserta Pelaksanaan Sidang TA.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $registrations->links() }}</div>
</section>
</div></x-app-layout>
