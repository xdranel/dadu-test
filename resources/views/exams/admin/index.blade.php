<x-app-layout>
    <x-slot name="header">{{ $title }}</x-slot>

    @php
        $selection = $semester ? ['academic_period_id' => $semester->id] : [];
        $printAttendance = $period && auth()->user()->can('exams_print_attendance');
        $attendanceIds = $printAttendance ? $schedules->filter(fn ($row) => $row->activeRoomBookings->isNotEmpty())
            ->map(fn ($row) => (string) $row->id)->values() : collect();
    @endphp

    <div class="space-y-5">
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

        @if ($roomImport = session('exam_import_rooms'))
            <section class="campus-card space-y-2 p-5">
                <h2 class="font-semibold">Hasil Penetapan Ruang dari Impor</h2>
                <p class="text-sm text-slate-600">{{ $roomImport['assigned'] }} jadwal mendapat ruang · {{ count($roomImport['issues']) }} perlu diperiksa</p>
                @if ($roomImport['issues'])
                    <details class="text-sm" open>
                        <summary class="cursor-pointer font-medium text-slate-700">Rincian jadwal yang perlu diperiksa</summary>
                        <ul class="mt-2 max-h-72 space-y-2 overflow-y-auto">
                            @foreach ($roomImport['issues'] as $issue)
                                <li class="border-t border-slate-100 pt-2">
                                    <span class="font-medium">Baris {{ $issue['row'] ?? '—' }} · {{ $issue['code'] }} · {{ $issue['class'] }}</span>
                                    <span class="block text-slate-600">{{ $issue['message'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @endif

        <section class="campus-card flex flex-wrap items-center justify-between gap-3 p-5">
            <div>
                <h2 class="font-semibold">Pelaksanaan Ujian</h2>
                <p class="mt-1 text-sm text-slate-600">
                    @if ($period)
                        {{ $period->exam_starts_at->format('d/m/Y H:i') }} – {{ $period->exam_ends_at->format('d/m/Y H:i') }} WIB
                    @else
                        Jadwal pelaksanaan belum diatur.
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                @canany(['exams_manage_period', 'exams_publish'])
                    <a class="btn btn-secondary" href="{{ route('admin.exams.period.' . $type . '.settings', $selection) }}">
                        Kelola Pelaksanaan
                    </a>
                @endcanany
                @if ($period && auth()->user()->can('exams_create'))
                    <a class="btn btn-primary" href="{{ route('admin.exams.period.schedules.create', [$type, $period]) }}">
                        <x-action-icon name="plus" /> Tambah Jadwal Ujian
                    </a>
                @endif
            </div>
        </section>

        @if ($semesters->isNotEmpty())
            <form method="GET" action="{{ route('admin.exams.period.' . $type) }}" class="campus-card flex flex-wrap items-end gap-3 p-5">
                <label class="campus-label min-w-48 flex-1">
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
                <label class="campus-label min-w-48 flex-1">
                    Mata Kuliah atau Kelas
                    <input class="campus-input mt-1" type="search" name="q" value="{{ $search }}" maxlength="100">
                </label>
                <button class="btn btn-primary" type="submit">Terapkan</button>
                <a class="btn btn-secondary" href="{{ route('admin.exams.period.' . $type) }}">Reset</a>
            </form>
        @endif

        @if ($period && auth()->user()->can('exams_import'))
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
        @endif

        <section class="campus-card overflow-hidden" x-data="{ selected: [], selectable: @js($attendanceIds) }">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <h2 class="font-semibold">Jadwal Ujian</h2>
                @if ($attendanceIds->isNotEmpty())
                    <form id="print-exam-attendance" method="POST" action="{{ route('admin.exams.period.attendance.batch', [$type, $period]) }}">
                        @csrf
                        <button type="submit" class="btn btn-secondary" disabled x-bind:disabled="!selected.length">
                            Cetak Presensi <span x-show="selected.length" x-text="selected.length"></span>
                        </button>
                    </form>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                        <tr>
                            <th scope="col" class="px-4 py-3">Tanggal</th>
                            <th scope="col" class="px-4 py-3">Jam</th>
                            <th scope="col" class="px-4 py-3">Mata Kuliah</th>
                            <th scope="col" class="px-4 py-3">Kelas</th>
                            <th scope="col" class="px-4 py-3">Ruangan</th>
                            <th scope="col" class="px-4 py-3">Dosen</th>
                            <th scope="col" class="px-4 py-3">Jenis Ujian</th>
                            <th scope="col" class="px-4 py-3">Catatan</th>
                            <th scope="col" class="px-4 py-3">Peserta Saat Impor</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            @if ($printAttendance)
                                <th scope="col" class="px-4 py-3">
                                    <input type="checkbox" aria-label="Pilih semua jadwal pada halaman ini"
                                           @disabled($attendanceIds->isEmpty())
                                           x-bind:checked="selectable.length > 0 && selected.length === selectable.length"
                                           x-on:change="selected = $event.target.checked ? [...selectable] : []">
                                </th>
                            @endif
                            <th scope="col" class="px-4 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($schedules ?? [] as $schedule)
                            @php($input = $schedule->assessmentData())
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3">{{ $schedule->proposed_starts_at?->locale('id')->translatedFormat('l j F Y') ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($schedule->proposed_starts_at && $schedule->proposed_ends_at)
                                        {{ $schedule->proposed_starts_at->format('H:i') }}–{{ $schedule->proposed_ends_at->format('H:i') }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="min-w-36 px-4 py-3">
                                    <div class="font-semibold">{{ $schedule->course_name ?: $schedule->course_code }}</div>
                                    @if ($schedule->course_name)
                                        <div class="text-xs text-slate-500">{{ $schedule->course_code }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $schedule->course_class }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @forelse ($schedule->activeRoomBookings as $booking)
                                        <div>
                                            {{ $booking->room->room_code }}
                                            @if ($booking->exam_participant_group !== 'all')
                                                <span class="text-xs text-slate-500">{{ $booking->exam_participant_group === 'odd' ? 'Ganjil' : 'Genap' }}</span>
                                            @endif
                                        </div>
                                    @empty
                                        @php($preferred = implode(', ', array_filter([$input['room_1'] ?? null, $input['room_2'] ?? null])))
                                        {{ $preferred ?: '—' }}
                                        @if ($preferred)
                                            <div class="text-xs text-slate-500">Dari Excel</div>
                                        @endif
                                    @endforelse
                                </td>
                                <td class="px-4 py-3">{{ implode(', ', array_filter([$input['lecturer_1'] ?? null, $input['lecturer_2'] ?? null])) ?: '—' }}</td>
                                <td class="px-4 py-3">{{ $input['assessment'] ?? '—' }}</td>
                                <td class="max-w-60 break-words px-4 py-3">{{ $input['rules'] ?? '—' }}</td>
                                <td class="px-4 py-3">{{ $schedule->preview_participants }}</td>
                                <td class="px-4 py-3">
                                    @if ($schedule->is_visible_to_students)
                                        <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">Terbit</span>
                                    @elseif ($schedule->activeRoomBookings->isNotEmpty())
                                        <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">Terjadwal</span>
                                    @else
                                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">Draft</span>
                                    @endif
                                </td>
                                @if ($printAttendance)
                                    <td class="px-4 py-3">
                                        @if ($schedule->activeRoomBookings->isNotEmpty())
                                            <input type="checkbox" name="selected[]" value="{{ $schedule->id }}" form="print-exam-attendance"
                                                   aria-label="Pilih {{ $schedule->course_code }} {{ $schedule->course_class }}" x-model="selected">
                                        @endif
                                    </td>
                                @endif
                                <td class="whitespace-nowrap px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <a class="btn btn-secondary" href="{{ route('admin.exams.period.schedules.show', [$type, $schedule]) }}">
                                            <x-action-icon name="eye" /> Detail
                                        </a>
                                        @can('exams_assign_room')
                                            @include('exams.admin.room-actions')
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $printAttendance ? 12 : 11 }}" class="px-4 py-10 text-center text-slate-500">
                                    {{ $search !== '' ? 'Tidak ada jadwal ujian yang cocok dengan pencarian.' : 'Belum ada jadwal ujian untuk semester ini.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($schedules?->hasPages())
                <div class="p-4">{{ $schedules->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
