<x-app-layout>
    <x-slot name="header">Review Pelaksanaan Yudisium</x-slot>

    @php
        $firstPeriods = $periods->whereNotNull('academic_period_id')->unique('academic_period_id')->keyBy('academic_period_id');
        $effectivePeriod = static fn ($registration) => $registration->executionPeriod
            ?? ($registration->outcome_academic_period_id
                ? $firstPeriods->get($registration->outcome_academic_period_id)
                : $registration->period);
        $canEdit = static fn ($registration) => in_array($effectivePeriod($registration)?->id, $openPeriodIds, true);
        $hasSelectable = $registrations->getCollection()->contains(
            fn ($registration) => $canEdit($registration) && $registration->execution_result === 'pending'
        );
    @endphp

    <div class="space-y-5">
        @include('sidang_ta_execution.partials.notices')

        @if($canManage || $activeSettings->isNotEmpty())
        <section class="campus-card space-y-3 p-5">
            <h2 class="font-bold text-slate-800">Pelaksanaan Yudisium</h2>
            @if($canManage)
                <a class="btn btn-secondary" href="{{ route('admin.graduation-execution.settings') }}">
                    <x-action-icon name="edit" /> Kelola Pelaksanaan
                </a>
            @endif
            @if($activeSettings->isNotEmpty())
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach($activeSettings as $setting)
                        @include('sidang_ta_registrations.partials.period-countdown', [
                            'scheduleTitle' => $setting->period->name,
                            'scheduleKind' => 'graduation-execution',
                            'scheduleOpen' => $setting->start_at,
                            'scheduleClose' => $setting->end_at,
                        ])
                    @endforeach
                </div>
            @endif
        </section>
        @endif

        <form method="GET" action="{{ route('admin.graduation-execution.index') }}"
              class="filter-card grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <input type="hidden" name="per_page" value="{{ \App\Support\ReviewPagination::selection(request()) }}">
            @if($canManage)
                @include('review_filters.semester')
            @endif
            <label class="campus-label">Nama atau NIM
                <input name="search" class="campus-input mt-1" value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama atau NIM">
            </label>
            <label class="campus-label">Periode
                <select name="period" class="campus-select mt-1"
                        onchange="const scope = this.form.querySelector('[data-current-period-scope]'); if (scope && this.value) scope.checked = false;">
                    @if(($filters['period_scope'] ?? null) === 'current')
                        <option value="" disabled hidden selected>Pilih periode</option>
                    @endif
                    <option value="all">Semua periode</option>
                    @foreach($periods as $period)
                        <option value="{{ $period->getRouteKey() }}" @selected(($filters['period'] ?? null) === $period->getRouteKey())>{{ $period->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="campus-label">Hasil Yudisium
                <select name="status" class="campus-select mt-1">
                    <option value="">Semua hasil</option>
                    @foreach($resultLabels as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['status'] ?? null) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @if($canManage)
            <label class="campus-label">Program Studi
                <select name="study_program" class="campus-select mt-1">
                    <option value="">Semua prodi</option>
                    @foreach($studyPrograms as $program)
                        <option value="{{ $program }}" @selected(($filters['study_program'] ?? null) === $program)>{{ $program }}</option>
                    @endforeach
                </select>
            </label>
            @endif
            <label class="campus-label">Alasan Pending
                <select name="pending_reason" class="campus-select mt-1">
                    <option value="">Semua alasan</option>
                    @foreach($pendingLabels as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['pending_reason'] ?? null) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="col-span-full flex flex-wrap items-center gap-2">
                <button type="submit" class="btn btn-primary"><x-action-icon name="search" /> Terapkan</button>
                <a class="btn btn-secondary" href="{{ route('admin.graduation-execution.index') }}"><x-action-icon name="reset" /> Reset</a>
                @if($canManage)
                    @if($counts['total'] > 0)
                        <a class="btn btn-success" href="{{ route('admin.graduation-execution.export', $filters) }}"><x-action-icon name="download" /> Export Excel</a>
                    @else
                        <button class="btn btn-success cursor-not-allowed opacity-50" type="button" disabled><x-action-icon name="download" /> Export Excel</button>
                    @endif
                @endif
            </div>
        </form>

        <x-review-counts :labels="['total' => 'Total'] + $resultLabels" :counts="$counts" count-attribute="data-graduation-execution-count" />

        @php
            $bulkLimit = \App\Support\ReviewPagination::BULK_LIMIT;
        @endphp
        <section class="campus-card overflow-hidden" @if($canManage) x-data="{
            selected: @js(collect(old('ids', []))->filter(fn ($id) => is_scalar($id))->map(fn ($id) => (string) $id)->values()->all()),
            result: @js(old('result', '')),
            participants() { return Array.from(this.$root.querySelectorAll('[data-graduation-execution-participant]')); },
            selectAll(checked) { this.selected = checked ? this.participants().map(item => item.value) : []; },
            syncSelectAll() {
                if (!this.$refs.selectAll) return;
                const checked = this.participants().filter(item => this.selected.includes(item.value)).length;
                this.$refs.selectAll.checked = checked > 0 && checked === this.participants().length;
                this.$refs.selectAll.indeterminate = checked > 0 && !this.$refs.selectAll.checked;
                this.$refs.selectAll.disabled = this.participants().length === 0 || this.participants().length > {{ $bulkLimit }};
            }
        }" x-effect="selected; syncSelectAll()" @endif>
            <x-review-page-size :filters="$filterParameters" />
            @if($hasSelectable)
                <form id="graduation-bulk-outcomes" method="POST" action="{{ route('admin.graduation-execution.outcomes') }}"
                      class="grid items-end gap-3 border-b border-slate-100 p-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                    @csrf
                    @include('graduation_execution.partials.outcome-fields', ['selectedResult' => ''])
                    <button type="submit" class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!selected.length || selected.length > {{ $bulkLimit }}">
                        <x-action-icon name="check" /> Terapkan hasil
                    </button>
                    @if($registrations->count() > $bulkLimit)
                        <p class="text-xs text-slate-600 sm:col-span-full">Pilih maksimal {{ $bulkLimit }} peserta per penyimpanan.</p>
                    @endif
                </form>
            @endif

            <div class="overflow-x-auto">
                <table @class(['w-full text-left text-sm', 'min-w-[1100px]' => $canManage, 'min-w-[700px]' => !$canManage])>
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            @foreach(['Mahasiswa', 'Prodi', 'Periode', 'Hasil Yudisium', 'Predikat Lulus'] as $label)
                                <th class="px-4 py-3" scope="col">{{ $label }}</th>
                            @endforeach
                            @if($canManage)
                            <th class="px-4 py-3" scope="col">Catatan Input Manual</th>
                            <th class="px-4 py-3 text-center" scope="col">
                                <label class="inline-flex items-center gap-2 whitespace-nowrap">
                                    <input type="checkbox" x-ref="selectAll" x-on:change="selectAll($event.target.checked)"
                                           aria-label="Pilih semua peserta pada halaman ini" @disabled(!$hasSelectable)
                                           class="h-4 w-4 rounded border-slate-300 accent-[#DA2D3B]">
                                    Pilih semua
                                </label>
                            </th>
                            @endif
                            <th class="px-4 py-3" scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($registrations as $registration)
                            @php($rowPeriod = $effectivePeriod($registration))
                            <tr class="align-top hover:bg-slate-50" data-graduation-execution-row="{{ $registration->id }}">
                                <td class="px-4 py-4">
                                    <p class="font-semibold text-slate-800">{{ $registration->student_name }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $registration->student_number }}</p>
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-600">{{ $registration->study_program ?: 'Belum tersedia' }}</td>
                                <td class="px-4 py-4 text-xs text-slate-600">
                                    {{ $rowPeriod?->name ?? ($registration->outcome_academic_period_id ? 'Menunggu periode Yudisium pertama' : ($registration->graduation_period ?: 'Belum tersedia')) }}
                                    @if($registration->outcomeAcademicPeriod && $registration->outcome_academic_period_id !== $registration->period?->academic_period_id)
                                        <p class="mt-1 text-slate-500">Dilanjutkan ke {{ $registration->outcomeAcademicPeriod->label }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-4">
                                    @if($canManage && $canEdit($registration) && $registration->execution_result === 'pending')
                                        <form method="POST" action="{{ route('admin.graduation-execution.outcomes') }}" x-data="{ result: '' }" class="space-y-2">
                                            @csrf
                                            <input type="hidden" name="ids[]" value="{{ $registration->id }}">
                                            <input type="hidden" name="versions[{{ $registration->id }}]" value="{{ $registration->execution_version }}">
                                            @include('graduation_execution.partials.outcome-fields', ['selectedResult' => '', 'resultPlaceholder' => $resultLabels[$registration->execution_result]])
                                            <button type="submit" class="btn btn-secondary" x-show="result" x-cloak>Simpan</button>
                                        </form>
                                    @else
                                        @include('graduation_execution.partials.result')
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-600">
                                    @include('graduation_execution.partials.predicate')
                                </td>
                                @if($canManage)
                                <td class="min-w-56 px-4 py-4">
                                    @if($canEdit($registration))
                                        @include('graduation_execution.partials.note-form', ['compactNote' => true])
                                    @else
                                        <p class="whitespace-pre-wrap break-words text-xs text-slate-600">{{ $registration->execution_notes ?: '—' }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-center">
                                    @if($canEdit($registration) && $registration->execution_result === 'pending')
                                        <input type="checkbox" form="graduation-bulk-outcomes" name="ids[]" value="{{ $registration->id }}"
                                               aria-label="Pilih {{ $registration->student_name }}" x-model="selected"
                                               :disabled="selected.length >= {{ $bulkLimit }} && !selected.includes($el.value)"
                                               data-graduation-execution-participant class="h-4 w-4 rounded border-slate-300 accent-[#DA2D3B]">
                                        <input type="hidden" form="graduation-bulk-outcomes" name="versions[{{ $registration->id }}]" value="{{ $registration->execution_version }}"
                                               :disabled="!selected.includes(@js((string) $registration->id))">
                                    @endif
                                </td>
                                @endif
                                <td class="px-4 py-4">
                                    <a class="btn btn-secondary" href="{{ route('admin.graduation-execution.show', $registration) }}">
                                        <x-action-icon name="eye" /> Tinjau
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $canManage ? 8 : 6 }}" class="px-4 py-12 text-center text-sm text-slate-500">
                                {{ $hasUserFilters ? 'Tidak ada peserta yang cocok dengan filter.' : 'Belum ada peserta Pelaksanaan Yudisium.' }}
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $registrations->links() }}</div>
        </section>
    </div>
</x-app-layout>
