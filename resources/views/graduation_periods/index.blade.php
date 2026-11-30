<x-app-layout>
    <x-slot name="header">Pengaturan Periode Yudisium</x-slot>

    <div class="mx-auto max-w-5xl space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold text-slate-800">Periode &amp; Jadwal Yudisium</h2>
                <p class="mt-1 text-sm text-slate-500">Beberapa periode dapat aktif bersamaan.</p>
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

        @foreach(collect([null])->concat($periods) as $period)
            @php
                $isSubmitted = $errors->any() && (string) old('period_id', '') === (string) $period?->id;
                $value = fn ($field, $default = null) => $isSubmitted ? old($field, $default) : $default;
            @endphp
            @if($period)
                @php
                    $scheduleAvailable = !$period->isClosed() || ($period->is_revision_active && !$period->revisionHasExpired());
                @endphp
                <details data-graduation-period-id="{{ $period->id }}" class="campus-card group p-5" @if($scheduleAvailable || $isSubmitted) open @endif>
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
                    @unless($period->revisionIsConfigured())
                        <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-800">Jadwal revisi periode lama belum diatur. Lengkapi kedua jadwal saat menyimpan perubahan.</p>
                    @endunless
            @else
                <section class="campus-card p-5">
                    <h3 class="font-bold text-slate-800">Tambah periode</h3>
            @endif

                    <form method="POST" action="{{ $period ? route('admin.graduation-periods.update', $period) : route('admin.graduation-periods.store') }}" class="mt-4 grid gap-4 md:grid-cols-2">
                        @csrf
                        @if($period)
                            @method('PUT')
                            <input type="hidden" name="period_id" value="{{ $period->id }}">
                        @endif

                        <label class="campus-label">Nama periode
                            <input class="campus-input mt-1" name="name" maxlength="255" value="{{ $value('name', $period?->name) }}" required>
                        </label>
                        <label class="campus-label">Keterangan
                            <textarea class="campus-input mt-1 !h-auto" name="description" rows="2">{{ $value('description', $period?->description) }}</textarea>
                        </label>

                        @foreach([
                            'Pendaftaran Yudisium' => ['open_at' => 'Pendaftaran dibuka', 'close_at' => 'Pendaftaran ditutup'],
                            'Verifikasi / Revisi Berkas' => ['revision_open_at' => 'Verifikasi/revisi dibuka', 'revision_close_at' => 'Verifikasi/revisi ditutup'],
                        ] as $legend => $dates)
                            <fieldset class="grid min-w-0 gap-3 rounded-xl border border-slate-200 px-4 pb-3 pt-1 md:col-span-2 md:grid-cols-2">
                                <legend class="px-1 text-sm font-semibold text-slate-800">{{ $legend }}</legend>
                                @foreach($dates as $field => $label)
                                    <label class="campus-label min-w-0">{{ $label }}
                                        <input class="campus-input mt-1 min-w-0" type="datetime-local" name="{{ $field }}" value="{{ $value($field, $period?->{$field}?->format('Y-m-d\TH:i')) }}" required>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endforeach

                        <div class="flex flex-wrap gap-x-5 gap-y-3 md:col-span-2">
                            @foreach(['is_active' => 'Pendaftaran aktif', 'is_revision_active' => 'Revisi aktif', 'show_to_students' => 'Tampilkan jadwal ke mahasiswa'] as $field => $label)
                                <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                    <input type="hidden" name="{{ $field }}" value="0">
                                    <input type="checkbox" name="{{ $field }}" value="1" @checked($value($field, $period?->{$field}))>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        <p class="text-xs text-slate-500 md:col-span-2">Jadwal mahasiswa mengikuti pilihan tampilkan jadwal dan otomatis hilang setelah kedua jadwal selesai.</p>

                        <div class="md:col-span-2">
                            <button type="submit" class="btn btn-primary">{{ $period ? 'Simpan perubahan' : 'Tambah periode' }}</button>
                            @if($period)
                                <button type="submit" form="delete-graduation-period-{{ $period->id }}" class="btn-danger-outline">Hapus periode</button>
                            @endif
                        </div>
                    </form>
            @if($period)
                    <form id="delete-graduation-period-{{ $period->id }}" method="POST" action="{{ route('admin.graduation-periods.destroy', $period) }}" onsubmit="return confirm('Hapus periode ini? Periode yang sudah digunakan tidak dapat dihapus.');">
                        @csrf
                        @method('DELETE')
                    </form>
                </details>
            @else
                </section>
            @endif
        @endforeach

        @if($periods->isEmpty())
            <p class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">Belum ada periode pendaftaran.</p>
        @endif
    </div>
</x-app-layout>
