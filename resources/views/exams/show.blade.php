<x-app-layout>
    <x-slot name="header">Detail {{ $title }}</x-slot>

    <div class="space-y-5">
        <a class="btn btn-secondary" href="{{ $listUrl }}">Kembali ke Jadwal Ujian</a>

        @if (session('success'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</p>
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
                <div>
                    <h2 class="text-lg font-bold">{{ $schedule->course_name ?: $schedule->course_code }}</h2>
                    <p class="text-sm text-slate-600">{{ $schedule->course_code }} · {{ $schedule->course_class }}</p>
                </div>
                @if ($canAssignRooms)
                    @include('exams.admin.room-actions', ['input' => $assessment])
                @endif
            </div>
            <dl class="grid gap-4 sm:grid-cols-3">
                <div>
                    <dt class="text-xs font-semibold text-slate-600">Tanggal</dt>
                    <dd>{{ $schedule->proposed_starts_at?->locale('id')->translatedFormat('l j F Y') ?? 'Belum dijadwalkan' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-slate-600">Jam</dt>
                    <dd>
                        @if ($schedule->proposed_starts_at && $schedule->proposed_ends_at)
                            {{ $schedule->proposed_starts_at->format('H:i') }}–{{ $schedule->proposed_ends_at->format('H:i') }} WIB
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-slate-600">Ruangan</dt>
                    @forelse ($schedule->activeRoomBookings as $booking)
                        <dd>
                            {{ $booking->room->room_code }}
                            @if ($booking->exam_participant_group !== 'all')
                                <span class="text-xs text-slate-500">{{ $booking->exam_participant_group === 'odd' ? 'Ganjil' : 'Genap' }}</span>
                            @endif
                            @if (($showProctors ?? false) && auth()->user()->can('exams_print_attendance'))
                                <a class="ml-2 text-sm font-semibold text-slate-700 underline"
                                   href="{{ route('admin.exams.period.attendance', [$type, $schedule, $booking]) }}">Cetak Presensi</a>
                            @endif
                        </dd>
                    @empty
                        <dd>Belum ditetapkan</dd>
                    @endforelse
                </div>
            </dl>
        </section>

        @if (($showProctors ?? false) && $schedule->activeRoomBookings->isNotEmpty())
            <section class="campus-card space-y-3 p-5">
                <h2 class="font-semibold">Pengawas Ujian</h2>
                @foreach ($schedule->activeRoomBookings as $booking)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
                        <span>{{ $booking->room->room_code }}</span>
                        @include('exams.admin.proctor-action')
                    </div>
                @endforeach
            </section>
        @endif

        @if ($canEditSlot && $schedule->activeRoomBookings->isEmpty() && ! \App\Support\ExamPlottingOptions::isNoAssessment($assessment['assessment'] ?? null))
            <form class="campus-card space-y-4 p-5" method="POST"
                  action="{{ route('admin.exams.period.schedules.update', [$type, $schedule]) }}" x-data>
                @csrf
                @method('PUT')
                <h2 class="font-semibold">Ubah Tanggal dan Jam Ujian</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="campus-label">
                        Tanggal Ujian
                        <input class="campus-input mt-1" type="date" name="exam_date"
                               min="{{ $period->exam_starts_at->toDateString() }}" max="{{ $period->exam_ends_at->toDateString() }}"
                               value="{{ old('exam_date', $schedule->proposed_starts_at?->toDateString()) }}" required>
                    </label>
                    <label class="campus-label">
                        Jam Mulai
                        <input class="campus-input mt-1" type="time" name="start_time"
                               value="{{ old('start_time', $schedule->proposed_starts_at?->format('H:i')) }}" required>
                    </label>
                    <label class="campus-label">
                        Jam Selesai
                        <input class="campus-input mt-1" type="time" name="end_time"
                               value="{{ old('end_time', $schedule->proposed_ends_at?->format('H:i')) }}" required>
                    </label>
                </div>
                <button type="button" class="btn btn-primary" x-on:click="$dispatch('open-modal', 'confirm-exam-slot')">
                    Simpan Jadwal
                </button>
                <x-modal name="confirm-exam-slot" maxWidth="md" focusable>
                    <div class="space-y-4 p-6">
                        <h3 class="text-lg font-semibold">Simpan tanggal dan jam ujian?</h3>
                        <p class="text-sm text-slate-600">Periksa kembali tanggal dan jam untuk kelas {{ $schedule->course_class }}.</p>
                        <div class="flex justify-end gap-3">
                            <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'confirm-exam-slot')">Kembali</button>
                            <button type="submit" class="btn btn-primary">Simpan Jadwal</button>
                        </div>
                    </div>
                </x-modal>
            </form>
        @endif

        <section class="campus-card space-y-3 p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-semibold">Pengaturan Asesmen</h2>
                @if (($showProctors ?? false) && $canEditSlot)
                    <a class="btn btn-secondary" href="{{ route('admin.exams.period.assessment.edit', [$type, $schedule]) }}">
                        <x-action-icon name="edit" /> Edit Asesmen
                    </a>
                @endif
            </div>
            <dl class="grid gap-4 sm:grid-cols-2">
                @foreach (\App\Support\ExamPlottingOptions::FIELDS as $field => [$label])
                    @if (filled($assessment[$field] ?? null))
                        <div>
                            <dt class="text-xs font-semibold text-slate-600">{{ $label }}</dt>
                            <dd>{{ $assessment[$field] }}</dd>
                        </div>
                    @endif
                @endforeach
                @if (filled($assessment['rules'] ?? null))
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-semibold text-slate-600">Aturan Ujian</dt>
                        <dd class="whitespace-pre-wrap break-words">{{ $assessment['rules'] }}</dd>
                    </div>
                @endif
                @foreach ($links as $label => $url)
                    <div>
                        <dt class="text-xs font-semibold text-slate-600">{{ $label }}</dt>
                        <dd><a class="font-semibold text-blue-700 underline" href="{{ $url }}" target="_blank" rel="noopener noreferrer">Lihat di Google Drive</a></dd>
                    </div>
                @endforeach
            </dl>
        </section>

        @include('exams.proctor.notes-review')

        <section class="campus-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <h2 class="font-semibold">Peserta KRS</h2>
                <form class="flex flex-wrap items-end gap-2" method="GET" action="{{ $detailUrl }}">
                    @foreach ($filterIdentity as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <label class="campus-label">
                        NIM atau Nama
                        <input class="campus-input mt-1" type="search" name="q" value="{{ $search }}" maxlength="100">
                    </label>
                    <button type="submit" class="btn btn-secondary">Cari</button>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                        <tr>
                            <th scope="col" class="px-4 py-3">NIM</th>
                            <th scope="col" class="px-4 py-3">Nama</th>
                            @if ($schedule->splitsParticipants())
                                <th scope="col" class="px-4 py-3">Kelompok</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($participants as $participant)
                            <tr>
                                <td class="px-4 py-3">{{ $participant->student_number }}</td>
                                <td class="px-4 py-3">{{ $participant->name }}</td>
                                @if ($schedule->splitsParticipants())
                                    <td class="px-4 py-3">
                                        {{ preg_match('/^\d+$/D', $participant->student_number) ? ((int) substr($participant->student_number, -1) % 2 ? 'Ganjil' : 'Genap') : 'Perlu ditinjau' }}
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $schedule->splitsParticipants() ? 3 : 2 }}" class="px-4 py-8 text-center text-slate-500">
                                    {{ $search !== '' ? 'Tidak ada peserta yang cocok dengan pencarian.' : 'Belum ada peserta KRS untuk kelas ini.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($participants->hasPages())
                <div class="p-4">{{ $participants->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
