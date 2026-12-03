<x-app-layout>
    <x-slot name="header">Pengaturan Periode Yudisium</x-slot>

    <div class="mx-auto max-w-5xl space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div class="max-w-2xl">
                <h2 class="text-xl font-bold text-slate-800">Periode &amp; Jadwal Yudisium</h2>
                <p class="mt-1 text-sm leading-relaxed text-slate-500">Beberapa periode dapat aktif bersamaan.</p>
            </div>
            <a class="btn btn-secondary" href="{{ route('admin.graduation-registrations.index') }}">Kembali ke Review Yudisium</a>
        </header>

        @if(session('success'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                <p class="font-bold">Periksa data periode</p>
                <ul class="mt-1 list-inside list-disc">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @include('academic_periods.partials.review-period-scope', ['settingsRoute' => 'admin.graduation-periods.index'])

        @foreach(($showPeriodHistory ? $periods : collect([null])->concat($periods)) as $period)
            @php
                $isSubmitted = $errors->any() && (string) old('period_id', '') === (string) $period?->id;
                $value = fn ($field, $default = null) => $isSubmitted ? old($field, $default) : $default;
            @endphp
            @if($period)
                @php
                    $scheduleAvailable = !$showPeriodHistory && (!$period->isClosed() || ($period->is_revision_active && !$period->revisionHasExpired()));
                    $scheduleArchived = $showPeriodHistory;
                @endphp
                <details data-graduation-period-id="{{ $period->id }}" class="group rounded-xl border border-slate-200 bg-white p-5 shadow-sm" @if($scheduleAvailable || $isSubmitted) open @endif>
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-bold text-slate-800 [&::-webkit-details-marker]:hidden">
                        <span>{{ $period->name }}</span>
                        <svg aria-hidden="true" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/></svg>
                    </summary>
                    <div class="mt-4 space-y-4">
                        <p class="text-xs text-slate-500">Semester Akademik · {{ $period->academicPeriod?->label ?? 'Belum tertaut' }}</p>
                        <div class="grid gap-3 md:grid-cols-2">
                            @include('sidang_ta_registrations.partials.period-countdown', [
                                'scheduleEnabled' => $period->is_active, 'scheduleKind' => 'registration',
                                'scheduleTitle' => 'Pendaftaran Yudisium', 'scheduleOpen' => $period->open_at, 'scheduleClose' => $period->close_at,
                            ])
                            @include('sidang_ta_registrations.partials.period-countdown', [
                                'scheduleEnabled' => $period->is_revision_active, 'scheduleKind' => 'revision',
                                'scheduleTitle' => 'Tanggal Verifikasi Berkas', 'scheduleOpen' => $period->revision_open_at, 'scheduleClose' => $period->revision_close_at,
                            ])
                        </div>
                        @unless($period->revisionIsConfigured())
                            <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800">Jadwal revisi periode lama belum diatur. Lengkapi kedua jadwal saat menyimpan perubahan.</p>
                        @endunless
            @endif

                    <form method="POST" action="{{ $period ? route('admin.graduation-periods.update', $period) : route('admin.graduation-periods.store') }}"
                          @class(['grid md:grid-cols-2', 'gap-3' => $period, 'gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm' => !$period])>
                        @csrf
                        @if($period)
                            @method('PUT')
                            <input type="hidden" name="period_id" value="{{ $period->id }}">
                        @else
                            <h3 class="font-bold md:col-span-2">Tambah periode</h3>
                        @endif

                        <label class="campus-label">Nama periode
                            <input class="campus-input mt-1" name="name" maxlength="255" value="{{ $value('name', $period?->name) }}" required>
                        </label>
                        <label class="campus-label">Keterangan
                            <input class="campus-input mt-1" name="description" value="{{ $value('description', $period?->description) }}">
                        </label>
                        @include('academic_periods.partials.review-semester-selector', [
                            'selectedSemester' => $value('academic_period_id', $period ? $period->academic_period_id : $currentAcademicPeriod?->id),
                            'required' => !$period,
                        ])

                        @foreach([
                            'Pendaftaran Yudisium' => ['open_at' => 'Dibuka', 'close_at' => 'Tenggat'],
                            'Tanggal Verifikasi Berkas' => ['revision_open_at' => 'Mulai verifikasi', 'revision_close_at' => 'Selesai verifikasi'],
                        ] as $title => $dates)
                            <h4 @class(['font-semibold text-slate-800 md:col-span-2', 'border-t border-slate-200 pt-3' => !$loop->first])>{{ $title }}</h4>
                            @foreach($dates as $field => $label)
                                <label class="campus-label">{{ $label }}
                                    <input class="campus-input mt-1" type="datetime-local" name="{{ $field }}" value="{{ $value($field, $period?->{$field}?->format('Y-m-d\TH:i')) }}" required>
                                </label>
                            @endforeach
                        @endforeach

                        @foreach(['is_active' => 'Pendaftaran aktif', 'is_revision_active' => 'Revisi aktif', 'show_to_students' => 'Tampilkan jadwal ke mahasiswa'] as $field => $label)
                            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                <input type="hidden" name="{{ $field }}" value="0">
                                <input type="checkbox" name="{{ $field }}" value="1" @checked($value($field, $period?->{$field}))>
                                {{ $label }}
                            </label>
                        @endforeach
                        <p class="text-xs text-slate-500 md:col-span-2">Jadwal mahasiswa mengikuti pilihan tampilkan jadwal dan otomatis hilang setelah kedua jadwal selesai.</p>

                        <div class="md:col-span-2">
                            <button type="submit" class="btn btn-primary">{{ $period ? 'Simpan perubahan' : 'Simpan periode' }}</button>
                        </div>
                    </form>
            @if($period)
                    </div>
                </details>
            @endif
        @endforeach

        @if($periods->isEmpty())
            <p class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">Belum ada periode pendaftaran.</p>
        @endif
    </div>
</x-app-layout>
