@php
    $staffView = ! $adminMode && $bookings->first()?->examProctor?->kind === 'staff';
    $printIdentities = $adminMode && isset($printPeriod);
    $identityIds = $printIdentities ? $printable->keys()->map(fn ($id) => (string) $id) : collect();
@endphp
<section class="campus-card overflow-hidden" x-data="{ selected: [], selectable: @js($identityIds) }">
    @if ($printIdentities)
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold">Bukti Identitas Pengawas</h2>
            <form id="print-exam-identities" method="POST" action="{{ route('admin.exam-proctors.identities', $printPeriod) }}">
                @csrf
                <button type="submit" class="btn btn-secondary" disabled x-bind:disabled="!selected.length">
                    Cetak KTM/KTP <span x-show="selected.length" x-text="selected.length"></span>
                </button>
            </form>
        </div>
    @endif
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Jam</th>
                    <th class="px-4 py-3">Mata Kuliah</th><th class="px-4 py-3">Ruangan</th>
                    <th class="px-4 py-3">Dosen</th>
                    @if ($adminMode || $staffView)
                        <th class="px-4 py-3">Jenis Ujian</th><th class="px-4 py-3">Aturan Ujian</th>
                    @endif
                    @if ($adminMode)
                        <th class="px-4 py-3">Pengawas</th>
                    @endif
                    @if ($printIdentities)
                        <th class="px-4 py-3">Foto Identitas</th>
                        <th class="px-4 py-3">
                            <input type="checkbox" aria-label="Pilih semua pengawas non-dosen pada halaman ini"
                                   @disabled($identityIds->isEmpty())
                                   x-bind:checked="selectable.length > 0 && selected.length === selectable.length"
                                   x-on:change="selected = $event.target.checked ? [...selectable] : []">
                        </th>
                    @endif
                    <th class="px-4 py-3">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($bookings ?? [] as $booking)
                    @php($class = $booking->examClassSchedule)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3">{{ $booking->start_date->locale('id')->translatedFormat('l j F Y') }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ substr($booking->start_time, 0, 5) }}–{{ substr($booking->end_time, 0, 5) }} WIB</td>
                        <td class="px-4 py-3">
                            <span class="font-semibold">{{ $class->course_name ?: $class->course_code }}</span>
                            <p class="text-xs text-slate-600">{{ strtoupper($class->period->type) }} · {{ $class->course_code }} · {{ $class->course_class }}</p>
                        </td>
                        <td class="px-4 py-3">{{ $booking->room->room_code }}
                            @if (in_array($booking->exam_participant_group, ['odd', 'even'], true))
                                <span class="text-xs text-slate-600">{{ $booking->exam_participant_group === 'odd' ? 'Ganjil' : 'Genap' }}</span>
                            @endif
                        </td>
                        <td class="min-w-32 px-4 py-3">{{ $lecturerNames->get($class->id) ?: '—' }}</td>
                        @if ($adminMode || $staffView)
                            @php($assessment = $class->assessmentData())
                            <td class="px-4 py-3">{{ $assessment['assessment'] ?? '—' }}</td>
                            <td class="max-w-56 break-words px-4 py-3">{{ $assessment['rules'] ?? '—' }}</td>
                        @endif
                        @if ($adminMode)
                            <td class="px-4 py-3">@include('exams.admin.proctor-action')</td>
                            @if ($printIdentities)
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($printable->has($booking->id))
                                        {{ $printable[$booking->id] ? 'Sudah diunggah' : 'Belum diunggah' }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($printable->has($booking->id))
                                        <input type="checkbox" name="selected[]" value="{{ $booking->id }}" form="print-exam-identities"
                                               aria-label="Pilih pengawas untuk ruang {{ $booking->room->room_code }}" x-model="selected">
                                    @endif
                                </td>
                            @endif
                            <td class="px-4 py-3">
                                <a class="btn btn-secondary" href="{{ route('admin.exam-proctors.show', $booking) }}">
                                    <x-action-icon name="eye" /> Detail
                                </a>
                            </td>
                        @else
                            <td class="px-4 py-3">
                                @if (now()->gte($booking->examStartsAt()))
                                    <a class="btn btn-secondary" href="{{ route('exams.proctor.show', $booking) }}">Detail</a>
                                @else
                                    <span class="text-xs text-slate-500">Belum dimulai</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $adminMode ? ($printIdentities ? 11 : 9) : ($staffView ? 8 : 6) }}" class="px-4 py-8 text-center text-slate-500">Belum ada jadwal pengawasan ujian.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($bookings?->hasPages())
        <div class="p-4">{{ $bookings->links() }}</div>
    @endif
</section>
