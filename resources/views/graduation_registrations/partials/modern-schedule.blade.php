@php
    $compactSchedule = $compactSchedule ?? false;
    if ($compactSchedule) {
        $cardClose = $schedulePeriod->revisionIsConfigured() && $schedulePeriod->revision_close_at->gt($schedulePeriod->close_at)
            ? $schedulePeriod->revision_close_at : $schedulePeriod->close_at;
    }
@endphp
<section data-period-schedule="{{ $schedulePeriod->id }}" class="{{ $compactSchedule ? 'campus-card p-4 space-y-3' : 'campus-card space-y-4 p-5' }}"
         @if($compactSchedule) x-data="sidangTaPeriodCountdown(0, @js($cardClose->getTimestampMs()))" x-show="status !== 'Ditutup'" @endif>
    <h2 class="{{ $compactSchedule ? 'break-words text-sm font-bold text-slate-800' : 'font-bold text-slate-800' }}">{{ $schedulePeriod->name }}</h2>
    <div class="{{ $compactSchedule ? 'grid gap-3 md:grid-cols-2' : 'grid gap-4 md:grid-cols-2' }}">
        @include('sidang_ta_registrations.partials.period-countdown', [
            'scheduleEnabled' => $schedulePeriod->is_active,
            'scheduleKind' => 'registration',
            'scheduleTitle' => 'Jadwal Pendaftaran Yudisium',
            'scheduleOpen' => $schedulePeriod->open_at,
            'scheduleClose' => $schedulePeriod->close_at,
        ])
        @include('sidang_ta_registrations.partials.period-countdown', [
            'scheduleEnabled' => $schedulePeriod->is_revision_active,
            'scheduleKind' => 'revision',
            'scheduleTitle' => 'Jadwal Verifikasi Berkas',
            'scheduleOpen' => $schedulePeriod->revision_open_at,
            'scheduleClose' => $schedulePeriod->revision_close_at,
        ])
    </div>
</section>
