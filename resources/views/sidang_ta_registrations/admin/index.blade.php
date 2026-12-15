<x-app-layout>
    <x-slot name="header">Review Sidang TA</x-slot>
    @php
        $statusLabels = \App\Services\SidangTaReviewQuery::STATUSES;
        $validationLabels = \App\Models\SidangTaRegistration::STATEMENT_VALIDATION_LABELS;
        $canValidateStatements = auth()->user()->can('manage-sidang-ta-statement-validation');
        $groupTitles = ['iGracias & Akademik', 'Pembayaran & Dokumen', 'Biodata'];
    @endphp
    <div data-ta-review-hub class="space-y-5">
        @if(session('success'))
            <div role="status"
                 class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                {{ session('success') }}
            </div>
        @endif
        @if($errors->any())
            <div role="alert"
                 class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                {{ $errors->first() }}
            </div>
        @endif
        @if($canViewRegistrations)
            <div data-ta-review-data class="space-y-5">
                <div class="space-y-4">
                    <section data-ta-period-card class="campus-card space-y-3 p-4">
                        <h3 class="text-sm font-bold text-slate-800">{{ isset($filters['period']) ? 'Periode terpilih' : 'Periode aktif' }}</h3>
                        @can('sidang_ta_period_read')
                            <a data-manage-ta-periods href="{{ route('admin.sidang-ta-periods.index') }}" class="btn btn-secondary">Kelola Periode</a>
                        @endcan
                        <div class="space-y-3">
                            @forelse($periodCards as $period)
                                @php
                                    $scheduleArchived = $currentAcademicPeriod && (int) $period->academic_period_id !== $currentAcademicPeriod->id;
                                @endphp
                                <details data-ta-period-banner="{{ $period->id }}" class="group rounded-xl border border-slate-200 bg-white p-4" @if(!$scheduleArchived && !$period->schedulesAreClosed()) open @endif>
                                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-bold text-slate-800 [&::-webkit-details-marker]:hidden">
                                        <span>{{ $period->name }}</span>
                                        <svg aria-hidden="true" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/></svg>
                                    </summary>
                                    <div class="mt-4">@include('sidang_ta_registrations.partials.period-schedule', ['schedulePeriod' => $period, 'hideScheduleTitle' => true])</div>
                                </details>
                            @empty
                                <p data-ta-no-period
                                   class="rounded-xl border border-dashed border-slate-300 bg-white p-4 text-sm text-slate-500">
                                    {{ isset($filters['period']) ? 'Periode terpilih tidak tersedia.' : 'Belum ada periode aktif. Riwayat pengajuan tetap dapat ditinjau.' }}
                                </p>
                            @endforelse
                        </div>
                    </section>

                </div>
                <form data-ta-filters method="GET" action="{{ route('admin.sidang-ta-registrations.index') }}"
                      class="filter-card grid gap-3 md:grid-cols-2 {{ $scopedProgram === null ? 'xl:grid-cols-4' : 'lg:grid-cols-3' }}">
                    <input type="hidden" name="per_page" value="{{ \App\Support\ReviewPagination::selection(request()) }}">
                    @if($canReview)
                        @include('review_filters.semester')
                    @endif
                    <label class="campus-label">Nama atau NIM
                        <input class="campus-input mt-1" name="search" value="{{ $filters['search'] ?? '' }}"
                               placeholder="Cari nama atau NIM">
                    </label>
                    <label class="campus-label">Periode
                        <select class="campus-select mt-1" name="period" onchange="const scope = this.form.querySelector('[data-current-period-scope]'); if (scope && this.value) scope.checked = false;">
                            @if(($filters['period_scope'] ?? null) === 'current')
                                <option value="" disabled hidden selected>Pilih periode</option>
                            @endif
                            <option value="all">Semua periode</option>
                            @foreach($periods as $period)
                                <option value="{{ $period->getRouteKey() }}" @selected(($filters['period'] ?? null) == $period->id)>
                                    {{ $period->name }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label class="campus-label">Status
                        <select class="campus-select mt-1" name="status">
                            <option value="">Semua status</option>
                            @foreach($statusLabels as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    @if($scopedProgram === null)
                        <label class="campus-label">Program Studi
                            <select class="campus-select mt-1" name="study_program">
                                <option value="">Semua prodi</option>
                                @if(isset($filters['study_program']) && !$studyPrograms->contains($filters['study_program']))
                                    <option value="{{ $filters['study_program'] }}" selected>{{ $filters['study_program'] }}
                                    </option>
                                @endif
                                @foreach($studyPrograms as $program)
                                    <option value="{{ $program }}" @selected(($filters['study_program'] ?? '') === $program)>
                                        {{ $program }}
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <div class="col-span-full flex flex-wrap items-center gap-2">
                        <button type="submit" class="btn btn-primary">
                            Terapkan
                        </button>
                        <a data-ta-reset href="{{ route('admin.sidang-ta-registrations.index') }}" class="btn btn-secondary">
                            Reset
                        </a>
                        @if($canReview)
                            @if($counts['total'] > 0)
                                <a data-ta-export href="{{ route('admin.sidang-ta-registrations.export', $filterParameters) }}" class="btn btn-success">
                                    <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-width="1.7" stroke-linejoin="round" d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zm0 0v6h6M8 12l5 6m0-6l-5 6"/></svg>
                                    Export Excel
                                </a>
                            @else
                                <button data-ta-export-empty type="button" disabled class="btn btn-success cursor-not-allowed opacity-50" title="Tidak ada pengajuan untuk diekspor">Export Excel</button>
                            @endif
                        @endif
                    </div>
                </form>
                <x-review-counts :labels="['total' => 'Total'] + $statusLabels" :counts="$counts" count-attribute="data-ta-stat" />
                @if($canValidateStatements)
                    @include('sidang_ta_registrations.admin.partials.statement-validation-import')
                @endif
                @php
                    $bulkLimit = \App\Support\ReviewPagination::BULK_LIMIT;
                @endphp
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" @if($canValidateStatements) x-data="{ selected: [], status: '', validationStatus: '' }" @endif>
                    <x-review-page-size :filters="$filterParameters" />
                    @if($canValidateStatements && $registrations->isNotEmpty())
                        <form id="ta-bulk-statement-validation" method="POST"
                              action="{{ route('admin.sidang-ta-registrations.statement-validation.update') }}"
                              class="flex flex-wrap items-end gap-2 border-b border-slate-100 p-4">
                            @csrf
                            <label class="campus-label">Validasi surat pernyataan pilihan
                                <select class="campus-select mt-1" name="validation_status" x-model="validationStatus">
                                    <option value="">Biarkan status validasi</option>
                                    @foreach($validationLabels as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <x-registration-list-status />
                            <button type="submit" class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50" :disabled="!selected.length || (!status && !validationStatus)">
                                Simpan pilihan
                            </button>
                            @if($registrations->count() > $bulkLimit)
                                <p class="w-full text-xs text-slate-600">Pilih maksimal {{ $bulkLimit }} pengajuan per penyimpanan.</p>
                            @endif
                        </form>
                    @endif
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1100px] text-left text-sm">
                            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Mahasiswa</th>
                                <th class="px-4 py-3">Prodi</th>
                                <th class="px-4 py-3">Periode</th>
                                <th class="px-4 py-3">Dikirim</th>
                                @foreach($groupTitles as $title)
                                    <th class="px-4 py-3">{{ $title }}</th>
                                @endforeach
                                <th class="px-4 py-3">Status</th>
                                @if($canValidateStatements)
                                    <th class="px-4 py-3">Validasi Surat Pernyataan</th>
                                    <th class="px-4 py-3">
                                        @if($registrations->isNotEmpty() && $registrations->count() <= $bulkLimit)
                                            <input type="checkbox" class="rounded border-slate-300 text-red-600" aria-label="Pilih semua pengajuan pada halaman ini"
                                                   x-bind:checked="selected.length === {{ $registrations->count() }}"
                                                   x-on:change="selected = $event.target.checked ? @js($registrations->getCollection()->map->getRouteKey()->all()) : []">
                                        @endif
                                    </th>
                                @endif
                                <th class="px-4 py-3">Aksi</th>
                            </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                            @forelse($registrations as $registration)
                                @php
                                    $requiredTypes = \App\Support\SidangTaReviewEligibility::requiredTypes($registration);
                                    $rowGroups = \App\Support\SidangTaReviewEligibility::groups($registration);
                                @endphp
                                <tr data-ta-row="{{ $registration->id }}" class="hover:bg-slate-50">
                                    <td class="px-4 py-4">
                                        <p class="font-semibold text-slate-800">{{ $registration->student_name }}</p>
                                        <p class="mt-1 text-xs text-slate-500">{{ $registration->student_number }}</p>
                                    </td>
                                    <td class="px-4 py-4 text-xs text-slate-600">
                                        {{ $registration->study_program ?: 'Belum tersedia' }}
                                    </td>
                                    <td class="px-4 py-4 text-xs text-slate-600">
                                        {{ $registration->period?->name ?? 'Periode tidak tersedia' }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-4 text-xs text-slate-600">
                                        {{ $registration->submitted_at?->format('d/m/Y H:i') ?? '-' }}
                                    </td>
                                    @foreach($rowGroups as $types)
                                        <td class="px-4 py-4">
                                            <div class="flex max-w-32 flex-wrap gap-1.5">@include('sidang_ta_registrations.admin.partials.document-icons')</div>
                                        </td>
                                    @endforeach
                                    <td class="px-4 py-4">
                                        @if($canValidateStatements && in_array($registration->status, ['submitted', 'needs_review', 'rejected'], true))
                                            <form method="POST" action="{{ route('admin.sidang-ta-registrations.statement-validation.update') }}" x-data="{ status: '' }" class="space-y-2">
                                                @csrf
                                                <input type="hidden" name="registrations[]" value="{{ $registration->getRouteKey() }}">
                                                <input type="hidden" name="versions[{{ $registration->getRouteKey() }}]" value="{{ $registration->lock_version }}">
                                                <x-registration-list-status :current-status="$registration->status" :current="$statusLabels[$registration->status]" />
                                                <button type="submit" class="btn btn-secondary" x-show="status" x-cloak>Simpan</button>
                                            </form>
                                        @else
                                            <x-status-badge :status="$registration->status" :label="$statusLabels[$registration->status] ?? $registration->status"/>
                                        @endif
                                    </td>
                                    @if($canValidateStatements)
                                        @php
                                            $validationTone = match($registration->statement_validation_status) {
                                                'validated' => 'bg-status-approved-bg text-status-approved-text ring-status-approved-border',
                                                'pending' => 'bg-amber-50 text-amber-800 ring-amber-200',
                                                default => 'bg-slate-100 text-slate-600 ring-slate-300',
                                            };
                                        @endphp
                                        <td class="px-4 py-4">
                                            <form method="POST" action="{{ route('admin.sidang-ta-registrations.statement-validation.update') }}">
                                                @csrf
                                                <input type="hidden" name="registrations[]" value="{{ $registration->getRouteKey() }}">
                                                <select name="validation_status" aria-label="Validasi surat pernyataan NIM {{ $registration->student_number }}"
                                                        onchange="this.form.requestSubmit()"
                                                        class="whitespace-nowrap rounded-md border-0 py-1 pl-2.5 pr-8 text-xs font-semibold ring-1 {{ $validationTone }}">
                                                    @foreach($validationLabels as $value => $label)
                                                        <option class="bg-white text-slate-800" value="{{ $value }}" @selected($registration->statement_validation_status === $value)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                                <noscript><button type="submit" class="btn btn-secondary mt-2">Simpan</button></noscript>
                                            </form>
                                        </td>
                                        <td class="px-4 py-4">
                                            <input type="checkbox" class="rounded border-slate-300 text-red-600"
                                                   form="ta-bulk-statement-validation" name="registrations[]" value="{{ $registration->getRouteKey() }}"
                                                   :disabled="selected.length >= {{ $bulkLimit }} && !selected.includes($el.value)"
                                                   x-model="selected" aria-label="Pilih pengajuan NIM {{ $registration->student_number }}">
                                            <input type="hidden" form="ta-bulk-statement-validation" name="versions[{{ $registration->getRouteKey() }}]" value="{{ $registration->lock_version }}"
                                                   :disabled="!selected.includes(@js($registration->getRouteKey()))">
                                        </td>
                                    @endif
                                    <td class="px-4 py-4">
                                        <a data-ta-detail href="{{ route('admin.sidang-ta-registrations.show', $registration) }}"
                                           class="btn btn-secondary" aria-label="Tinjau pengajuan {{ $registration->student_name }}"
                                           title="Tinjau pengajuan">
                                            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none"
                                                 stroke="currentColor">
                                                <path stroke-width="1.7"
                                                      d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7z"/>
                                                <circle cx="12" cy="12" r="3" stroke-width="1.7"/>
                                            </svg>
                                            <span>Tinjau</span>
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canValidateStatements ? 11 : 9 }}" data-ta-empty class="px-4 py-12 text-center text-sm text-slate-500">
                                        @if($registrations->total() > 0)
                                            <p>Halaman ini tidak berisi pengajuan.</p>
                                            <a data-ta-first-page
                                               href="{{ $registrations->url(1) }}"
                                               class="mt-3 inline-flex font-semibold text-[#DA2D3B] hover:underline">Kembali
                                                ke halaman pertama
                                            </a>
                                        @else
                                            {{ $hasUserFilters
                                                ? 'Tidak ada pengajuan yang cocok dengan filter.' : 'Belum ada pengajuan Sidang TA.' }}
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="border-t border-slate-100 px-4 py-3">{{ $registrations->links() }}</div>
                </section>
            </div>
        @else
            <section data-ta-period-card data-ta-period-only class="campus-card space-y-2 p-5">
                @can('sidang_ta_period_read')
                    <a data-manage-ta-periods href="{{ route('admin.sidang-ta-periods.index') }}" class="btn btn-secondary">Kelola Periode</a>
                @endcan
                <h3 class="font-bold text-slate-800">
                    Pengaturan periode pendaftaran
                </h3>
                <p class="text-sm text-slate-500">
                    Gunakan Kelola Periode untuk melihat jadwal pendaftaran sidang tugas akhir.
                </p>
            </section>
        @endif
    </div>
    @if($canViewRegistrations)
        @include('sidang_ta_registrations.partials.document-preview-modal')
    @endif
</x-app-layout>
