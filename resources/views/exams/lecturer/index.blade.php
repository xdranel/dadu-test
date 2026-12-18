<x-app-layout>
    <x-slot name="header">{{ $title }}</x-slot>

    <div class="space-y-5">
        @if (session('success'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</p>
        @endif

        <section class="campus-card space-y-4 p-5">
            <form method="GET" action="{{ route('exams.lecturer.' . $type) }}" class="flex flex-wrap items-end gap-3">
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
                <button class="btn btn-primary" type="submit">Terapkan</button>
            </form>
            @if ($period)
                <p class="text-sm text-slate-600">
                    Plotting Dosen · {{ $period->plotting_starts_at->format('d/m/Y H:i') }} – {{ $period->plotting_ends_at->format('d/m/Y H:i') }} WIB
                </p>
                @unless ($canPlot)
                    <p class="text-sm text-slate-600">Plotting dosen sedang ditutup.</p>
                @endunless
            @endif
        </section>

        <section class="campus-card overflow-hidden">
            <h2 class="border-b border-slate-200 px-5 py-4 font-semibold">Jadwal Ujian Kelas Pengampu</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                        <tr>
                            <th scope="col" class="px-4 py-3">Tanggal</th>
                            <th scope="col" class="px-4 py-3">Jam</th>
                            <th scope="col" class="px-4 py-3">Mata Kuliah</th>
                            <th scope="col" class="px-4 py-3">Kelas</th>
                            <th scope="col" class="px-4 py-3">Ruangan</th>
                            <th scope="col" class="px-4 py-3">Jenis Ujian</th>
                            <th scope="col" class="px-4 py-3">Catatan</th>
                            <th scope="col" class="px-4 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($classes ?? [] as $class)
                            @php
                                $draft = $drafts->get($class->course_code."\0".$class->course_class);
                                $data = $draft?->assessmentData() ?? [];
                                $hasRoom = $draft?->activeRoomBookings->isNotEmpty();
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3">{{ $draft?->proposed_starts_at?->locale('id')->translatedFormat('l j F Y') ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($draft?->proposed_starts_at && $draft->proposed_ends_at)
                                        {{ $draft->proposed_starts_at->format('H:i') }}–{{ $draft->proposed_ends_at->format('H:i') }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="min-w-36 px-4 py-3">
                                    <div class="font-semibold">{{ $class->course_name }}</div>
                                    <div class="text-xs text-slate-500">{{ $class->course_code }}</div>
                                </td>
                                <td class="px-4 py-3">{{ $class->course_class }}</td>
                                <td class="px-4 py-3">{{ $hasRoom ? $draft->activeRoomBookings->pluck('room.room_code')->implode(', ') : '—' }}</td>
                                <td class="px-4 py-3">{{ $data['assessment'] ?? '—' }}</td>
                                <td class="max-w-56 break-words px-4 py-3">{{ $data['rules'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($draft)
                                        <a class="btn btn-secondary"
                                           href="{{ route('exams.lecturer.show', [$type, $period, 'course_code' => $class->course_code, 'course_class' => $class->course_class]) }}">
                                            <x-action-icon name="eye" /> Detail
                                        </a>
                                    @endif
                                    @if ($canPlot && !$hasRoom && $draft?->admin_input === null)
                                        <a class="btn btn-secondary"
                                           href="{{ route('exams.lecturer.form', [$type, $period, 'course_code' => $class->course_code, 'course_class' => $class->course_class]) }}">
                                            {{ $draft?->lecturer_input ? 'Ubah Plotting' : 'Tambahkan Ujian' }}
                                        </a>
                                    @elseif ($hasRoom)
                                        <span class="text-xs text-slate-500">Ruang ditetapkan</span>
                                    @elseif ($draft?->admin_input !== null)
                                        <span class="text-xs text-slate-500">Asesmen ditetapkan admin</span>
                                    @elseif (!$draft)
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-10 text-center text-slate-500">
                                    {{ $period ? 'Belum ada kelas pengampu pada semester ini.' : 'Periode ujian belum diatur untuk semester ini.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($classes?->hasPages())
                <div class="p-4">{{ $classes->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
