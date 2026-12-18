<x-app-layout>
    @php
        $type = $period->type;
        $title = $schedule ? 'Edit Asesmen Ujian' : 'Tambah Jadwal Ujian';
        $back = $schedule
            ? route('admin.exams.period.schedules.show', [$type, $schedule])
            : route('admin.exams.period.'.$type, ['academic_period_id' => $period->academic_period_id]);
    @endphp
    <x-slot name="header">{{ $title }}</x-slot>

    <div class="mx-auto max-w-5xl space-y-5">
        <a href="{{ $back }}" class="btn btn-secondary">{{ $schedule ? 'Kembali ke Detail Ujian' : 'Kembali ke Jadwal Ujian' }}</a>

        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @if (! $schedule && $classes->isEmpty())
            <p class="campus-card p-5 text-sm text-slate-600">Semua kelas KRS semester ini sudah memiliki jadwal, atau KRS belum tersedia.</p>
        @else
            <form method="POST" class="space-y-5"
                  action="{{ $schedule ? route('admin.exams.period.assessment.update', [$type, $schedule]) : route('admin.exams.period.schedules.store', [$type, $period]) }}"
                  x-data="{ assessment: @js(old('assessment', $values['assessment'] ?? '')), timing: @js(old('timing', $values['timing'] ?? '')) }">
                @csrf
                @if ($schedule)
                    @method('PUT')
                @endif
                <section class="campus-card overflow-hidden">
                    <h2 class="bg-violet-50 px-5 py-3 font-semibold text-violet-900">Informasi Kelas</h2>
                    <div class="space-y-3 p-5">
                        <p class="text-sm text-slate-600">{{ \App\Models\ExamPeriod::LABELS[$type] }} · {{ $semester->label }}</p>
                        @if ($schedule)
                            <p class="font-semibold">{{ $schedule->course_name }} · {{ $schedule->course_code }} · {{ $schedule->course_class }}</p>
                        @else
                            <label class="campus-label">Mata Kuliah dan Kelas KRS
                                <select class="campus-input mt-1" name="class_id" required>
                                    <option value="">Pilih kelas</option>
                                    @foreach ($classes as $class)
                                        <option value="{{ $class->id }}" @selected((string) old('class_id') === (string) $class->id)>
                                            {{ $class->course_code }} · {{ $class->course_name }} · {{ $class->course_class }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                    </div>
                </section>

                <section class="campus-card overflow-hidden">
                    <h2 class="bg-orange-50 px-5 py-3 font-semibold text-orange-900">Pengaturan Asesmen</h2>
                    <div class="space-y-4 p-5">
                        @include('exams.assessment-fields')
                    </div>
                </section>

                @unless ($schedule)
                    <section class="campus-card space-y-4 p-5" x-show="String(assessment).toUpperCase() !== @js($noAssessment)">
                        <h2 class="font-semibold">Jadwal Pelaksanaan</h2>
                        <p class="text-sm text-slate-600">Tanggal dan jam dapat diisi sekarang atau dari Detail Ujian.</p>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <label class="campus-label">Tanggal
                                <input class="campus-input mt-1" type="date" name="exam_date" value="{{ old('exam_date') }}"
                                       :disabled="String(assessment).toUpperCase() === @js($noAssessment)"
                                       min="{{ $period->exam_starts_at->toDateString() }}" max="{{ $period->exam_ends_at->toDateString() }}">
                            </label>
                            <label class="campus-label">Jam Mulai (WIB)
                                <input class="campus-input mt-1" type="time" name="start_time" value="{{ old('start_time') }}"
                                       :disabled="String(assessment).toUpperCase() === @js($noAssessment)">
                            </label>
                            <label class="campus-label">Jam Selesai (WIB)
                                <input class="campus-input mt-1" type="time" name="end_time" value="{{ old('end_time') }}"
                                       :disabled="String(assessment).toUpperCase() === @js($noAssessment)">
                            </label>
                        </div>
                    </section>
                @endunless

                <button type="button" class="btn btn-primary" x-on:click="$dispatch('open-modal', 'confirm-admin-exam')">Simpan</button>
                <x-modal name="confirm-admin-exam" maxWidth="md" focusable>
                    <div class="space-y-4 p-6">
                        <h3 class="text-lg font-semibold">{{ $schedule ? 'Simpan perubahan asesmen?' : 'Simpan jadwal ujian?' }}</h3>
                        <p class="text-sm text-slate-600">Jadwal mahasiswa diperbarui saat admin menerbitkan jadwal ujian.</p>
                        <div class="flex justify-end gap-3">
                            <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'confirm-admin-exam')">Kembali</button>
                            <button type="submit" class="btn btn-primary">Simpan</button>
                        </div>
                    </div>
                </x-modal>
            </form>
        @endif
    </div>
</x-app-layout>
