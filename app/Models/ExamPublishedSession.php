<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamPublishedSession extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'exam_period_id',
        'exam_class_schedule_id',
        'room_booking_request_id',
        'participant_group',
        'starts_at',
        'ends_at',
        'details',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'details' => 'array',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(ExamPeriod::class, 'exam_period_id');
    }

    public function roomBooking(): BelongsTo
    {
        return $this->belongsTo(RoomBookingRequest::class, 'room_booking_request_id');
    }

    public function scopeVisibleToStudents(Builder $query): Builder
    {
        return $query->whereHas('period', fn (Builder $period) => $period->visibleToStudents())
            ->where(fn (Builder $sessions) => $sessions->whereNull('room_booking_request_id')
                ->orWhereHas('roomBooking', fn (Builder $booking) => $booking
                    ->where('booking_origin', 'exam')->where('status', 'approved')));
    }
}
