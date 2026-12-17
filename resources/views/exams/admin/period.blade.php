<x-app-layout>
    <x-slot name="header">{{ $title }}</x-slot>

    <div class="mx-auto max-w-5xl space-y-5">
        @if (session('success'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                {{ session('success') }}
            </p>
        @endif
        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <section class="campus-card space-y-4 p-5">
            <h2 class="text-lg font-bold">Kelola Pelaksanaan Ujian</h2>
            @if ($semesters->isNotEmpty())
                <form method="GET" action="{{ route('admin.exams.period.' . $type) }}" class="flex flex-wrap items-end gap-3">
                    <label class="campus-label flex-1">
                        Semester Akademik
                        <select name="academic_period_id" class="campus-input mt-1" required>
                            <option value="" @selected(!$semester) disabled>Pilih semester akademik</option>
                            @foreach ($semesters as $option)
                                <option value="{{ $option->id }}" @selected($option->id === $semester?->id)>
                                    {{ $option->label }}{{ $option->is_active ? ' · Aktif' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn btn-secondary" type="submit">Terapkan</button>
                </form>
            @else
                <p class="text-sm text-slate-500">Belum ada semester akademik. Tambahkan di Pengaturan Periode Akademik KRS.</p>
            @endif
        </section>

        @if ($semester)
            <form method="POST" action="{{ route('admin.exams.period.save', $type) }}" class="campus-card space-y-4 p-5">
                @csrf
                @method('PUT')
                <input type="hidden" name="academic_period_id" value="{{ $semester->id }}">
                @foreach ([
                    'Plotting Dosen' => ['plotting_starts_at', 'plotting_ends_at'],
                    'Pelaksanaan Ujian' => ['exam_starts_at', 'exam_ends_at'],
                ] as $heading => [$start, $end])
                    <fieldset class="grid gap-3 md:grid-cols-2">
                        <legend class="mb-3 font-semibold">{{ $heading }}</legend>
                        @foreach ([$start => 'Mulai', $end => 'Selesai'] as $field => $label)
                            <label class="campus-label">
                                {{ $label }}
                                <input class="campus-input mt-1" type="datetime-local" name="{{ $field }}"
                                       value="{{ old($field, $period?->{$field}?->format('Y-m-d\TH:i')) }}" required>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
                <button class="btn btn-primary" type="submit">Simpan Jadwal</button>
            </form>

            @if ($period)
                <form method="POST" action="{{ route('admin.exams.period.preview', $type) }}"
                      enctype="multipart/form-data" class="campus-card space-y-3 p-5">
                    @csrf
                    <h2 class="font-semibold">Impor Jadwal RAW Master</h2>
                    <input type="hidden" name="academic_period_id" value="{{ $semester->id }}">
                    <div class="flex flex-wrap items-end gap-3">
                        <label class="campus-label min-w-0 flex-1">
                            File Excel
                            <input type="file" name="file" accept=".xlsx" class="campus-input mt-1" required>
                        </label>
                        <button class="btn btn-secondary" type="submit">Pratinjau Impor</button>
                    </div>
                </form>

                <section class="campus-card space-y-3 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-semibold">Publikasi Jadwal</h2>
                        <span @class(['rounded-full px-3 py-1 text-xs font-semibold', 'bg-emerald-50 text-emerald-800' => $period->published_at, 'bg-slate-100 text-slate-700' => !$period->published_at])>
                            {{ $period->published_at ? 'Terbit' : 'Draft' }}
                        </span>
                    </div>
                    <form method="POST" action="{{ route('admin.exams.period.publication', $type) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="academic_period_id" value="{{ $semester->id }}">
                        <input type="hidden" name="published" value="{{ $period->published_at ? 0 : 1 }}">
                        <button class="btn btn-secondary" type="submit">
                            {{ $period->published_at ? 'Tarik Publikasi' : 'Terbitkan Jadwal' }}
                        </button>
                    </form>
                </section>
            @endif
        @endif
    </div>
</x-app-layout>
