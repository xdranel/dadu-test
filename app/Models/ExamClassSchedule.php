<?php

namespace App\Models;

use App\Support\ExamPlottingOptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamClassSchedule extends Model
{
    protected $fillable = [
        'exam_period_id',
        'course_code',
        'course_class',
        'course_name',
        'proposed_starts_at',
        'proposed_ends_at',
        'preview_participants',
        'import_data',
    ];

    protected $casts = [
        'proposed_starts_at' => 'datetime',
        'proposed_ends_at' => 'datetime',
        'preview_participants' => 'integer',
        'import_data' => 'array',
        'lecturer_input' => 'array',
        'admin_input' => 'array',
    ];

    public function period()
    {
        return $this->belongsTo(ExamPeriod::class, 'exam_period_id');
    }

    public function publishedSessions(): HasMany
    {
        return $this->hasMany(ExamPublishedSession::class);
    }

    public function activeRoomBookings(): HasMany
    {
        return $this->hasMany(RoomBookingRequest::class)->where('booking_origin', 'exam')->where('status', 'approved');
    }

    public function assessmentData(): array
    {
        $fields = [...array_keys(ExamPlottingOptions::FIELDS), 'proposed_date', 'question_url', 'answer_url', 'rules'];
        $data = $this->import_data;
        foreach ([$this->lecturer_input, $this->admin_input] as $input) {
            if ($input !== null) {
                $data = array_replace($data, array_fill_keys($fields, null), $input);
            }
        }

        return $data;
    }

    public function usesPhysicalRoom(): bool
    {
        return mb_strtoupper(trim((string) ($this->assessmentData()['method'] ?? '')))
            === 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)';
    }

    public function followsTeachingSchedule(): bool
    {
        return in_array(mb_strtoupper(trim((string) ($this->assessmentData()['timing'] ?? ''))), [
            'SESUAI JADWAL PERKULIAHAN',
            'SESUAI JADWAL KELAS PERKULIAHAN',
        ], true);
    }

    public function splitsParticipants(): bool
    {
        return str_starts_with(mb_strtoupper(trim((string) ($this->assessmentData()['split'] ?? ''))), 'DIBAGI 2');
    }
}
