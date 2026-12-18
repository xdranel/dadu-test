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
    $bulkLimit = \App\Support\ReviewPagination::BULK_LIMIT;
@endphp
<form data-execution-filters method="GET" action="{{ route('admin.sidang-ta-execution.index') }}"
      class="filter-card grid gap-3 md:grid-cols-2 {{ $canReview ? 'xl:grid-cols-4' : 'lg:grid-cols-3' }}">
    <input type="hidden" name="per_page" value="{{ \App\Support\ReviewPagination::selection(request()) }}">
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
            <p class="text-xs text-slate-600 sm:col-span-full">Gunakan tanggal dd/mm/yyyy. Tipe TA yang kosong dianggap Individu. Cantumkan kode ruang yang sudah dikonfirmasi. Ruang tersebut dapat ditetapkan meskipun bertepatan dengan perkuliahan. Peminjaman di DADU tetap diperiksa. Jika kode ruang kosong, sistem mencari kelas yang tersedia pada jam di Excel.</p>
            <p class="text-xs text-slate-600 sm:col-span-full">Jika ruang tidak tersedia, tanggal dan jam tetap tersimpan sebagai rencana. Perbaiki baris di Excel lalu impor ulang. Jadwal yang sudah ditetapkan tetap dipertahankan.</p>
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
            selectedCount: 0,
            participants() {
                return Array.from(this.$root.querySelectorAll('[data-execution-participant]'));
            },
            selectAll(checked) {
                this.participants().forEach((participant) => participant.checked = checked);
                this.syncSelection();
            },
            syncSelection() {
                const participants = this.participants();
                this.selectedCount = participants.filter((participant) => participant.checked).length;
                participants.forEach((participant) => participant.disabled = !participant.checked && this.selectedCount >= {{ $bulkLimit }});
                this.$refs.selectAll.checked = this.selectedCount === participants.length;
                this.$refs.selectAll.indeterminate = this.selectedCount > 0 && this.selectedCount < participants.length;
            }
        }"
        x-init="syncSelection()"
    @endif>
    <x-review-page-size :filters="$filters" />
    @if($selectable !== [])
        <form id="execution-bulk-outcomes" method="POST" action="{{ route('admin.sidang-ta-execution.bulk-outcome') }}"
              class="flex flex-wrap items-end gap-2 border-b border-slate-100 p-4">
            @csrf
            <label class="campus-label">Hasil sidang peserta terpilih
                <select class="campus-select mt-1" name="status" required>
                    <option value="">Pilih hasil sidang</option>
                    <option value="passed">Lulus</option>
                    <option value="failed">Gagal</option>
                </select>
            </label>
            <button class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50" type="submit" x-bind:disabled="selectedCount === 0">
                Simpan pilihan
            </button>
            @if(count($selectable) > $bulkLimit)
                <p class="w-full text-xs text-slate-600">Pilih maksimal {{ $bulkLimit }} peserta per penyimpanan.</p>
            @endif
        </form>
    @endif
    <div class="overflow-x-auto">
        <table class="w-full min-w-[1040px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    @foreach(['Mahasiswa', 'Prodi', 'Periode', 'Judul TA', 'Pelaksanaan Sidang',
                        'Dosen Pembimbing', 'Dosen Penguji', 'Ruangan', 'Hasil Sidang'] as $label)
                        <th @class(['px-2.5 py-3', 'w-px whitespace-nowrap' => in_array($label, ['Pelaksanaan Sidang', 'Ruangan'], true)])
                            scope="col">{{ $label }}</th>
                    @endforeach
                    @if($selectable !== [])
                        <th class="px-2.5 py-3" scope="col">
                                <input type="checkbox" x-ref="selectAll" x-on:change="selectAll($event.target.checked)"
                                       aria-label="Pilih semua peserta pada halaman ini"
                                       @disabled(count($selectable) > $bulkLimit)
                                       class="rounded border-slate-300 text-red-600">
                        </th>
                    @endif
                    <th class="px-2.5 py-3" scope="col">Tinjau</th>
                </tr>
            </thead>
            <tbody>
                @forelse($registrations as $registration)
                    @php
                        $info = $information[$registration->id];
                        $context = $registration->roomSchedule;
                        $room = $context?->booking?->status === 'approved' && in_array($context->state, ['confirmed', 'completed'], true)
                            ? $context->booking->room?->room_code : null;
                        $scheduled = $room !== null && filled($info['date'] ?? null);
                        $planned = $canReview && ! $context?->was_confirmed && ! $context?->booking
                            && filled($info['date'] ?? null);
                    @endphp
                    <tr class="border-t border-slate-100 align-top">
                        <td class="w-36 px-2.5 py-3"><p class="font-semibold">{{ $registration->student_name }}</p><p class="text-xs text-slate-500">{{ $registration->student_number }}</p></td>
                        <td class="w-24 px-2.5 py-3">{{ $registration->study_program }}</td>
                        <td class="w-28 px-2.5 py-3">{{ $registration->period?->name }}</td>
                        <td class="w-48 px-2.5 py-3 [overflow-wrap:anywhere]">{{ filled($info['title'] ?? null) ? $info['title'] : '—' }}</td>
                        <td class="whitespace-nowrap px-2.5 py-3">
                            @if($scheduled || $planned)
                                <p>{{ \Carbon\Carbon::parse($info['date'])->locale('id')->translatedFormat('l j F Y') }}</p>
                                <p class="text-xs text-slate-500">{{ $info['start_time'] }}–{{ $info['end_time'] }} WIB</p>
                                @if($planned)
                                    <p class="text-xs text-slate-500">Rencana</p>
                                @endif
                            @else
                                —
                            @endif
                        </td>
                        @foreach(['advisor', 'examiner'] as $role)
                            <td class="w-24 text-xs px-2.5 py-3">
                                <p>1. {{ $info[$role.'_1_code'] ?? '—' }}</p>
                                <p>2. {{ $info[$role.'_2_code'] ?? '—' }}</p>
                            </td>
                        @endforeach
                        <td class="whitespace-nowrap px-2.5 py-3">{{ $room ?? '—' }}</td>
                        <td class="min-w-28 px-2.5 py-3">
                            @if(in_array($registration->id, $selectable, true))
                                <form method="POST" action="{{ route('admin.sidang-ta-execution.bulk-outcome') }}">
                                    @csrf
                                    <input type="hidden" name="participants[{{ $registration->getRouteKey() }}]" value="{{ $context->lock_version }}">
                                    <select class="campus-select" name="status" required aria-label="Hasil sidang {{ $registration->student_number }}"
                                            onchange="if (this.value) this.form.requestSubmit()">
                                        <option value="">Belum ada hasil</option>
                                        <option value="passed">Lulus</option>
                                        <option value="failed">Gagal</option>
                                    </select>
                                    <noscript><button class="btn btn-secondary" type="submit">Simpan</button></noscript>
                                </form>
                            @else
                                @include('sidang_ta_execution.partials.result', ['showIcon' => true, 'showCurrentStatus' => true])
                            @endif
                        </td>
                        @if($selectable !== [])
                            <td class="px-2.5 py-3">
                                @if(in_array($registration->id, $selectable, true))
                                    <input type="checkbox" form="execution-bulk-outcomes" name="participants[{{ $registration->getRouteKey() }}]"
                                           value="{{ $context->lock_version }}" aria-label="Pilih {{ $registration->student_name }}"
                                           data-execution-participant x-on:change="syncSelection()"
                                           class="rounded border-slate-300 text-red-600">
                                @endif
                            </td>
                        @endif
                        <td class="px-2.5 py-3">
                            <a class="btn btn-secondary" href="{{ route('admin.sidang-ta-execution.show', $registration) }}">
                                <x-action-icon name="eye" /> Tinjau
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="px-4 py-12 text-center text-sm text-slate-500">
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
