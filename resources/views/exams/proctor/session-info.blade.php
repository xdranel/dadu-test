<section class="campus-card space-y-4 p-5">
    <div>
        <h2 class="text-lg font-bold">{{ $schedule->course_name ?: $schedule->course_code }}</h2>
        <p class="text-sm text-slate-600">{{ strtoupper($schedule->period->type) }} · {{ $schedule->course_code }} · {{ $schedule->course_class }}</p>
    </div>
    <dl class="grid gap-4 sm:grid-cols-3">
        <div>
            <dt class="campus-label">Tanggal dan Jam</dt>
            <dd>{{ $booking->start_date->locale('id')->translatedFormat('l j F Y') }} · {{ $booking->examStartsAt()->format('H:i') }}–{{ $booking->examEndsAt()->format('H:i') }} WIB</dd>
        </div>
        <div>
            <dt class="campus-label">Ruangan</dt>
            <dd>{{ $booking->room->room_code }}</dd>
        </div>
        <div>
            <dt class="campus-label">Dosen</dt>
            <dd>{{ $lecturers ?: '—' }}</dd>
        </div>
        <div>
            <dt class="campus-label">Jenis Ujian</dt>
            <dd>{{ $assessment['assessment'] ?? '—' }}</dd>
        </div>
        <div class="sm:col-span-2">
            <dt class="campus-label">Aturan Ujian</dt>
            <dd class="whitespace-pre-wrap break-words">{{ $assessment['rules'] ?? '—' }}</dd>
        </div>
    </dl>
</section>
