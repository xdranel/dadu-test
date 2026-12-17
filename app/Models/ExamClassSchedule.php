<?php

namespace App\Models;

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
    ];

    public function activeRoomBookings(): HasMany
    {
        return $this->hasMany(RoomBookingRequest::class)->where('booking_origin', 'exam')->where('status', 'approved');
    }

    public function usesPhysicalRoom(): bool
    {
        return mb_strtoupper(trim((string) ($this->import_data['method'] ?? '')))
            === 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)';
    }

    public function splitsParticipants(): bool
    {
        return str_starts_with(mb_strtoupper(trim((string) ($this->import_data['split'] ?? ''))), 'DIBAGI 2');
    }
}
