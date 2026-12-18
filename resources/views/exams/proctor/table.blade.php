<section class="campus-card overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                <tr>
                    <th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Jam</th>
                    <th class="px-4 py-3">Mata Kuliah</th><th class="px-4 py-3">Ruangan</th>
                    @if ($adminMode)
                        <th class="px-4 py-3">Pengawas</th><th class="px-4 py-3">Aksi</th>
                    @endif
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
                        @if ($adminMode)
                            <td class="px-4 py-3">@include('exams.admin.proctor-action')</td>
                            <td class="px-4 py-3">
                                <a class="btn btn-secondary" href="{{ route('admin.exams.period.schedules.show', [$class->period->type, $class]) }}">Detail Ujian</a>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $adminMode ? 6 : 4 }}" class="px-4 py-8 text-center text-slate-500">Belum ada jadwal pengawasan ujian.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($bookings?->hasPages())
        <div class="p-4">{{ $bookings->links() }}</div>
    @endif
</section>
