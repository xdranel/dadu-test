<x-app-layout>
    <x-slot name="header">Detail Jadwal Pengawas</x-slot>

    <div class="space-y-5">
        <div class="flex flex-wrap justify-between gap-2">
            <a class="btn btn-secondary" href="{{ route('admin.exam-proctors.index', ['academic_period_id' => $period->academic_period_id, 'type' => $type]) }}">Kembali ke Jadwal Pengawas</a>
            <a class="btn btn-secondary" href="{{ route('admin.exams.period.schedules.show', [$type, $schedule]) }}">Detail Ujian</a>
        </div>

        @if (session('success'))
            <p role="status" class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-xl bg-rose-50 p-4 text-sm text-rose-800">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @include('exams.proctor.session-info')

        <section class="campus-card space-y-4 p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">Pengawas Ruangan</h2>
                @include('exams.admin.proctor-action')
            </div>
            <dl class="flex flex-wrap gap-x-8 gap-y-3 text-sm">
                @if ($assignment?->user)
                    <div>
                        <dt class="font-medium text-slate-600">Jenis Pengawas</dt>
                        <dd>{{ \App\Models\ExamProctorAssignment::LABELS[$assignment->kind] ?? '—' }}</dd>
                    </div>
                @endif
                @if ($canPrintIdentity)
                    <div>
                        <dt class="font-medium text-slate-600">Foto Identitas</dt>
                        <dd>{{ $identityUploaded ? 'Sudah diunggah' : 'Belum diunggah' }}</dd>
                    </div>
                @endif
            </dl>
            <div class="flex flex-wrap gap-2">
                @can('exams_print_attendance')
                    <a class="btn btn-secondary" href="{{ route('admin.exams.period.attendance', [$type, $schedule, $booking]) }}">Cetak Presensi</a>
                @endcan
                @if ($canPrintIdentity && $identityUploaded)
                    <form method="POST" action="{{ route('admin.exam-proctors.identities', $period) }}">
                        @csrf
                        <input type="hidden" name="selected[]" value="{{ $booking->id }}">
                        <button type="submit" class="btn btn-secondary">Cetak KTM/KTP</button>
                    </form>
                @endif
            </div>
        </section>

        @include('exams.proctor.notes-review', ['returnToProctor' => true])

        <section class="campus-card overflow-hidden">
            <div class="flex flex-wrap items-end justify-between gap-3 p-5">
                <div>
                    <h2 class="font-semibold">Peserta Ruangan</h2>
                    <p class="text-sm text-slate-600">{{ $participantCount }} peserta{{ match ($booking->exam_participant_group) {
                        'odd' => ' · NIM Ganjil', 'even' => ' · NIM Genap', default => '',
                    } }}</p>
                </div>
                <form method="GET" class="flex flex-wrap items-end gap-2" action="{{ route('admin.exam-proctors.show', $booking) }}">
                    <label class="campus-label">NIM atau Nama
                        <input type="search" name="q" class="campus-input mt-1" maxlength="100" value="{{ $search }}">
                    </label>
                    <button type="submit" class="btn btn-secondary">Cari</button>
                </form>
            </div>
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                    <tr><th scope="col" class="px-5 py-3">NIM</th><th scope="col" class="px-5 py-3">Nama</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($participants as $participant)
                        <tr>
                            <td class="px-5 py-3">{{ $participant['nim'] }}</td>
                            <td class="px-5 py-3">{{ $participant['name'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="px-5 py-6 text-center text-slate-500">{{ $search === '' ? 'Belum ada peserta untuk ruangan ini.' : 'Tidak ada peserta yang cocok.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
</x-app-layout>
