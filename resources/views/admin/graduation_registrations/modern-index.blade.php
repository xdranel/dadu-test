<x-app-layout>
    <x-slot name="header">Review Yudisium</x-slot>

    @php
        $selectedPeriod = $filters['period'] ?? null;
        $isArchived = fn ($period) => $currentAcademicPeriod && (int) $period->academic_period_id !== $currentAcademicPeriod->id;
        $scheduleAvailable = fn ($period) => !$isArchived($period) && (!$period->isClosed() || ($period->is_revision_active && !$period->revisionHasExpired()));
        $periodCards = $selectedPeriod === null
            ? $periods->filter($scheduleAvailable)
            : $periods->filter(fn ($period) => $period->public_id === $selectedPeriod);
        $legacyName = $selectedPeriod !== null && !ctype_digit($selectedPeriod) && !\Illuminate\Support\Str::isUuid($selectedPeriod)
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
                            'scheduleTitle' => 'Tanggal Revisi Mahasiswa', 'scheduleOpen' => $period->revision_open_at, 'scheduleClose' => $period->revision_close_at,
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
            <input type="hidden" name="per_page" value="{{ \App\Support\ReviewPagination::selection(request()) }}">
            @if($canReview)
                @include('review_filters.semester', ['filters' => $filters])
            @endif
            <label class="campus-label">Nama atau NIM
                <input class="campus-input mt-1" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama atau NIM">
            </label>
            <label class="campus-label">Periode
                <select class="campus-select mt-1" name="period" onchange="const scope = this.form.querySelector('[data-current-period-scope]'); if (scope && this.value) scope.checked = false;">
                    @if(($filters['period_scope'] ?? null) === 'current')
                        <option value="" disabled hidden selected>Pilih periode</option>
                    @endif
                    <option value="all">Semua periode</option>
                    @foreach($periods as $period)
                        <option value="{{ $period->getRouteKey() }}" @selected($periodCards->contains($period) && $selectedPeriod !== null)>{{ $period->name }}</option>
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

        @php
            $canChangeStatus = $canReview && auth()->user()->can('edit-graduation-payment');
            $bulkLimit = \App\Support\ReviewPagination::BULK_LIMIT;
            $selectable = $canChangeStatus ? $registrations->getCollection()->filter(fn ($registration) =>
                (int) $registration->requirements_version === 2 && $registration->execution_result === 'pending'
                && in_array($registration->status, ['submitted', 'needs_review', 'rejected'], true))->modelKeys() : [];
        @endphp
        <section class="campus-card overflow-hidden" @if($selectable) x-data="{ selected: [], status: '' }" @endif>
            <x-review-page-size :filters="$filters" />
            @if($selectable)
                <form id="graduation-list-status" method="POST" action="{{ route('admin.graduation-registrations.list-status') }}"
                      class="flex flex-wrap items-end gap-2 border-b border-slate-100 p-4">
                    @csrf
                    <x-registration-list-status />
                    <button type="submit" class="btn btn-primary disabled:opacity-50" :disabled="!selected.length || !status">Simpan pilihan</button>
                    @if(count($selectable) > $bulkLimit)
                        <p class="w-full text-xs text-slate-600">Pilih maksimal {{ $bulkLimit }} pengajuan per penyimpanan.</p>
                    @endif
                </form>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1100px] text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            @foreach(['Mahasiswa', 'Prodi', 'Periode', 'Dikirim', 'Predikat', 'Berkas Persyaratan', 'Berkas Predikat', 'Status'] as $heading)
                                <th scope="col" class="px-4 py-3">{{ $heading }}</th>
                            @endforeach
                            @if($selectable)
                                <th scope="col" class="px-4 py-3">
                                    @if(count($selectable) <= $bulkLimit)
                                        <input type="checkbox" class="rounded border-slate-300 text-red-600" aria-label="Pilih semua pengajuan pada halaman ini"
                                               :checked="selected.length === {{ count($selectable) }}"
                                               x-on:change="selected = $event.target.checked ? @js(array_map('strval', $selectable)) : []">
                                    @endif
                                </th>
                            @endif
                            <th scope="col" class="px-4 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($registrations as $registration)
                            @php
                                $requirements = \App\Support\GraduationRequirements::class;
                                $isModern = (int) $registration->requirements_version === 2;
                                $admission = $registration->academic_snapshot ?? [];
                                $admission['current_requirements'] ??= false;
                                $requiredTypes = $isModern ? array_keys($requirements::documentTypes($registration->submitted_payload ?? [], $admission)) : [];
                                $types = array_unique(array_merge($requiredTypes, $registration->documents->pluck('document_type')->all()));
                                $requiredTypes = $types;
                                $documentLabels = $requirements::allDocumentLabels() + \App\Models\GraduationRegistration::DOCUMENT_TYPES;
                                $hasPredikat = in_array($registration->honors_predicate, ['cumlaude', 'summa_cumlaude'], true);
                            @endphp
                            <tr>
                                <td class="px-4 py-4">
                                    <strong>{{ $registration->student_name }}</strong>
                                    <div class="mt-1 text-xs text-slate-500">{{ $registration->student_number }}</div>
                                </td>
                                <td class="px-4 py-4 text-xs text-slate-600">{{ $registration->study_program ?? '—' }}</td>
                                <td class="px-4 py-4 text-xs text-slate-600">
                                    {{ $registration->period?->name ?? $registration->graduation_period }}
                                    @unless($isModern)
                                        <span class="block text-xs text-amber-700">Pengajuan historis</span>
                                    @endunless
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-xs text-slate-600">{{ $registration->submitted_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td class="px-4 py-4">
                                    @if($hasPredikat)
                                        <strong>{{ $registration->honors_predicate_label }}</strong>
                                        <div class="mt-1 text-xs text-slate-500">{{ $criteria[$registration->predicate_criteria] ?? $registration->predicate_criteria_label }}</div>
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                                @foreach([2, 3] as $step)
                                    @php($stepTypes = array_filter($types, fn (string $type) => $requirements::documentStep($type) === $step))
                                    <td class="px-4 py-4">
                                        @if($stepTypes)
                                            <div class="flex max-w-48 flex-wrap gap-1.5">
                                                @include('sidang_ta_registrations.admin.partials.document-icons', [
                                                    'types' => $stepTypes,
                                                    'documentPreviewRoute' => 'graduation-registration-documents.preview',
                                                    'documentDownloadRoute' => 'graduation-registration-documents.download',
                                                ])
                                            </div>
                                        @else
                                            <span class="text-slate-500">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="px-4 py-4">
                                    @if(in_array($registration->id, $selectable, true))
                                        <form method="POST" action="{{ route('admin.graduation-registrations.list-status') }}" x-data="{ status: '' }" class="space-y-2">
                                            @csrf
                                            <input type="hidden" name="registrations[]" value="{{ $registration->id }}">
                                            <input type="hidden" name="versions[{{ $registration->id }}]" value="{{ $registration->lock_version }}">
                                            <x-registration-list-status :current-status="$registration->status" :current="$registration->status_label" />
                                            <button type="submit" class="btn btn-secondary" x-show="status" x-cloak>Simpan</button>
                                        </form>
                                    @else
                                        <x-status-badge :status="$registration->status" :label="$registration->status_label" />
                                    @endif
                                </td>
                                @if($selectable)
                                    <td class="px-4 py-4">
                                        @if(in_array($registration->id, $selectable, true))
                                            <input type="checkbox" class="rounded border-slate-300 text-red-600" x-model="selected"
                                                   form="graduation-list-status" name="registrations[]" value="{{ $registration->id }}"
                                                   :disabled="selected.length >= {{ $bulkLimit }} && !selected.includes($el.value)"
                                                   aria-label="Pilih pengajuan {{ $registration->student_number }}">
                                            <input type="hidden" form="graduation-list-status" name="versions[{{ $registration->id }}]" value="{{ $registration->lock_version }}"
                                                   :disabled="!selected.includes(@js((string) $registration->id))">
                                        @endif
                                    </td>
                                @endif
                                <td class="px-4 py-4">
                                    <a class="btn btn-secondary" href="{{ route('admin.graduation-registrations.show', $registration) }}">
                                        <x-action-icon name="eye" /> Tinjau
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-12 text-center text-sm text-slate-500">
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
    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
