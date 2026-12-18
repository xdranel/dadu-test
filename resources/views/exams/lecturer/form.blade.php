<x-app-layout>
    <x-slot name="header">Plotting {{ $title }}</x-slot>

    <div class="mx-auto max-w-5xl space-y-5">
        <a class="btn btn-secondary" href="{{ route('exams.lecturer.' . $type, ['academic_period_id' => $period->academic_period_id]) }}">
            Kembali ke Jadwal Ujian
        </a>

        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <section class="campus-card overflow-hidden">
            <h2 class="bg-violet-50 px-5 py-3 font-semibold text-violet-900">Informasi Kelas</h2>
            <dl class="grid gap-4 p-5 sm:grid-cols-3">
                @foreach ([
                    'Program Studi' => $course->study_program,
                    'Kode MK' => $course->course_code,
                    'Nama MK' => $course->course_name,
                    'Kelas' => $course->course_class,
                    'Jumlah Mahasiswa' => $count,
                    'Kode Dosen' => $lecturerCodes->implode(', '),
                ] as $label => $value)
                    <div>
                        <dt class="text-xs text-slate-600">{{ $label }}</dt>
                        <dd class="font-semibold">{{ $value ?: '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <form class="campus-card overflow-hidden" method="POST" action="{{ route('exams.lecturer.save', [$type, $period]) }}"
              x-data="{ assessment: @js(old('assessment', $values['assessment'] ?? '')), timing: @js(old('timing', $values['timing'] ?? '')) }">
            @csrf
            @method('PUT')
            <input type="hidden" name="course_code" value="{{ $identity['course_code'] }}">
            <input type="hidden" name="course_class" value="{{ $identity['course_class'] }}">
            <h2 class="bg-orange-50 px-5 py-3 font-semibold text-orange-900">Pengaturan Asesmen</h2>
            <div class="space-y-4 p-5">
                @include('exams.assessment-fields')
                <button type="button" class="btn btn-primary" x-on:click="$dispatch('open-modal', 'confirm-lecturer-exam')">
                    Simpan Plotting
                </button>
            </div>

            <x-modal name="confirm-lecturer-exam" maxWidth="md" focusable>
                <div class="space-y-4 p-6">
                    <h3 class="text-lg font-semibold">Simpan plotting ujian?</h3>
                    <p class="text-sm text-slate-600">Periksa kembali pilihan asesmen untuk {{ $course->course_name }} kelas {{ $course->course_class }}.</p>
                    <div class="flex justify-end gap-3">
                        <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'confirm-lecturer-exam')">Kembali</button>
                        <button type="submit" class="btn btn-primary">Simpan Plotting</button>
                    </div>
                </div>
            </x-modal>
        </form>
    </div>
</x-app-layout>
