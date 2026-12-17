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
                <label class="campus-label">
                    {{ $fields['assessment'][0] }}
                    <select class="campus-input mt-1" name="assessment" x-model="assessment" required>
                        <option value="">Pilih jenis asesmen</option>
                        @foreach ($fields['assessment'][1] as $option)
                            <option value="{{ $option }}" @selected(old('assessment', $values['assessment'] ?? '') === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="grid gap-4 sm:grid-cols-2" x-show="assessment !== @js($noAssessment)">
                    @foreach (\Illuminate\Support\Arr::except($fields, ['assessment']) as $field => [$label, $choices])
                        <label class="campus-label">
                            {{ $label }}
                            <select class="campus-input mt-1" name="{{ $field }}" :required="assessment !== @js($noAssessment)"
                                    :disabled="assessment === @js($noAssessment)" @if ($field === 'timing') x-model="timing" @endif>
                                <option value="">Pilih {{ mb_strtolower($label) }}</option>
                                @foreach ($choices as $option)
                                    <option value="{{ $option }}" @selected(old($field, $values[$field] ?? '') === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach

                    <label class="campus-label" x-show="timing === @js($simultaneous)">
                        Tanggal Ujian Serentak se-TUNC
                        <input type="date" name="proposed_date" class="campus-input mt-1"
                               min="{{ $period->exam_starts_at->toDateString() }}" max="{{ $period->exam_ends_at->toDateString() }}"
                               value="{{ old('proposed_date', substr((string) ($values['proposed_date'] ?? ''), 0, 10)) }}"
                               :required="assessment !== @js($noAssessment) && timing === @js($simultaneous)"
                               :disabled="assessment === @js($noAssessment) || timing !== @js($simultaneous)">
                    </label>
                    @foreach (['question_url' => 'URL Soal Ujian', 'answer_url' => 'URL Lembar Jawaban Custom'] as $field => $label)
                        <label class="campus-label">
                            {{ $label }}
                            <input class="campus-input mt-1" type="url" name="{{ $field }}" maxlength="2048"
                                   value="{{ old($field, $values[$field] ?? '') }}">
                            <span class="mt-1 block text-xs normal-case text-slate-500">Gunakan tautan Google Drive dengan akses lihat saja.</span>
                        </label>
                    @endforeach
                    <label class="campus-label sm:col-span-2">
                        Aturan Ujian
                        <textarea name="rules" class="campus-input mt-1" rows="3" maxlength="2000">{{ old('rules', $values['rules'] ?? '') }}</textarea>
                    </label>
                </div>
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
