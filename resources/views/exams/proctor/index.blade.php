<x-app-layout>
    <x-slot name="header">Jadwal Pengawas</x-slot>
    <div class="space-y-4">
        @if (session('success'))
            <p role="status" class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</p>
        @endif
        @foreach ($profileBookings as $booking)
            @php
                $period = $booking->examClassSchedule->period;
                $profile = $profiles->get($period->id);
            @endphp
            <section class="campus-card flex flex-wrap items-center justify-between gap-3 p-5">
                <div>
                    <h2 class="font-semibold">Data Diri · {{ \App\Models\ExamPeriod::LABELS[$period->type] }}</h2>
                    @if ($profile)
                        <p class="mt-1 text-sm text-slate-600">{{ $profile->bank }} · {{ $profile->maskedAccount() }} · {{ $profile->account_holder }}</p>
                    @endif
                </div>
                @if ($profile)
                    <a class="btn btn-secondary" href="{{ route('exams.proctor.profile.photo', $booking) }}">Unduh Foto Identitas</a>
                @else
                    <a class="btn btn-primary" href="{{ route('exams.proctor.profile.show', $booking) }}">Isi Data Diri</a>
                @endif
            </section>
        @endforeach
        @include('exams.proctor.table', ['adminMode' => false])
    </div>
</x-app-layout>
