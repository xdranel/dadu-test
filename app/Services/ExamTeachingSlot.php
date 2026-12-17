<?php

namespace App\Services;

use App\Models\AcademicPeriod;
use App\Models\ExamClassSchedule;
use App\Models\ExamPeriod;
use App\Models\RoomScheduleSource;
use App\Models\RoomWeeklyPattern;
use App\Support\WeeklyRoomScheduleNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ExamTeachingSlot
{
    public function resolve(ExamPeriod $period, ExamClassSchedule $draft): array
    {
        $semester = AcademicPeriod::findOrFail($period->academic_period_id);
        if (! RoomScheduleSource::where('academic_period_id', $semester->id)->where('is_complete', true)->exists()) {
            $this->invalid('Sumber jadwal perkuliahan semester ini belum lengkap. Impor jadwal iGracias terlebih dahulu.');
        }

        $patterns = RoomWeeklyPattern::where('academic_period_id', $semester->id)
            ->where('course_code', WeeklyRoomScheduleNormalizer::courseKey($draft->course_code))
            ->where('course_class', WeeklyRoomScheduleNormalizer::courseKey($draft->course_class))
            ->distinct()->get(['weekday', 'room_id', 'start_time', 'end_time']);

        $fixedStart = $draft->proposed_starts_at;
        $fixedEnd = $draft->proposed_ends_at;
        $hasFixedSlot = $fixedStart !== null && $fixedEnd !== null;
        $from = max(CarbonImmutable::instance($period->exam_starts_at), CarbonImmutable::instance($semester->start_date)->startOfDay());
        $until = min(CarbonImmutable::instance($period->exam_ends_at), CarbonImmutable::instance($semester->end_date)->endOfDay());

        if ($hasFixedSlot) {
            $from = max($from, CarbonImmutable::instance($fixedStart)->startOfDay());
            $until = min($until, CarbonImmutable::instance($fixedStart)->endOfDay());
        }

        $match = null;
        foreach ($patterns as $pattern) {
            $offset = ($pattern->weekday + 7 - $from->dayOfWeekIso) % 7;
            for ($date = $from->startOfDay()->addDays($offset); $date <= $until; $date = $date->addWeek()) {
                $start = CarbonImmutable::parse($date->toDateString().' '.$pattern->start_time, $from->getTimezone());
                $end = CarbonImmutable::parse($date->toDateString().' '.$pattern->end_time, $from->getTimezone());
                if ($start < $from || $end > $until ||
                    ($hasFixedSlot && (! $start->equalTo($fixedStart) || ! $end->equalTo($fixedEnd)))) {
                    continue;
                }

                if ($match !== null) {
                    $this->invalid('Ada lebih dari satu slot perkuliahan yang cocok. Tentukan tanggal, jam, dan ruang kelas yang sesuai.');
                }

                $match = ['start' => $start, 'end' => $end, 'room_id' => $pattern->room_id];
            }
        }

        if ($match === null) {
            $this->invalid('Slot perkuliahan untuk kode MK dan kelas ini belum ditemukan. Impor ulang jadwal iGracias atau isi tanggal, jam, dan ruang secara manual.');
        }

        return $match;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['room_assignment' => $message]);
    }
}
