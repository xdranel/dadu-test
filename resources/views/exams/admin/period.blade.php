<x-app-layout>
    <x-slot name="header">Kelola Pelaksanaan {{ $title }}</x-slot>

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
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-bold">Kelola Pelaksanaan Ujian</h2>
                <a class="btn btn-secondary"
                   href="{{ route('admin.exams.period.' . $type, $semester ? ['academic_period_id' => $semester->id] : []) }}">
                    Kembali ke Jadwal Ujian
                </a>
            </div>
            @if ($semesters->isNotEmpty())
                <form method="GET" action="{{ route('admin.exams.period.' . $type . '.settings') }}" class="flex flex-wrap items-end gap-3">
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

        @if ($semester && auth()->user()->can('exams_manage_period'))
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
        @endif

        @if ($period && auth()->user()->can('exams_publish'))
            <section class="campus-card space-y-3 p-5" x-data>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold">Publikasi Jadwal</h2>
                    <span @class(['rounded-full px-3 py-1 text-xs font-semibold', 'bg-emerald-50 text-emerald-800' => $period->published_at, 'bg-slate-100 text-slate-700' => !$period->published_at])>
                        {{ $period->published_at ? 'Terbit' : 'Draft' }}
                    </span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary" x-on:click="$dispatch('open-modal', 'publish-exam-schedule')">
                        {{ $period->published_at ? 'Perbarui Publikasi' : 'Terbitkan Jadwal' }}
                    </button>
                    @if ($period->published_at)
                        <button type="button" class="btn btn-secondary" x-on:click="$dispatch('open-modal', 'withdraw-exam-schedule')">Tarik Publikasi</button>
                    @endif
                </div>

                @foreach ([1 => 'publish-exam-schedule', 0 => 'withdraw-exam-schedule'] as $publish => $modal)
                    @continue(!$publish && !$period->published_at)
                    <x-modal :name="$modal" maxWidth="md" focusable>
                        <form class="space-y-4 p-6" method="POST" action="{{ route('admin.exams.period.publication', $type) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="academic_period_id" value="{{ $semester->id }}">
                            <input type="hidden" name="published" value="{{ $publish }}">
                            <h3 class="text-lg font-semibold">{{ $publish ? 'Terbitkan jadwal ujian?' : 'Tarik publikasi jadwal ujian?' }}</h3>
                            <p class="text-sm text-slate-600">
                                {{ $publish
                                    ? 'Jadwal yang siap akan ditampilkan ke peserta KRS yang tercatat saat publikasi ini.'
                                    : 'Jadwal ujian semester ini akan disembunyikan dari mahasiswa.' }}
                            </p>
                            <div class="flex justify-end gap-3">
                                <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', @js($modal))">Kembali</button>
                                <button type="submit" class="btn btn-primary">{{ $publish ? 'Terbitkan Jadwal' : 'Tarik Publikasi' }}</button>
                            </div>
                        </form>
                    </x-modal>
                @endforeach
            </section>
        @endif
    </div>
</x-app-layout>
