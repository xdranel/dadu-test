<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamProctorAssignment extends Model
{
    public const LABELS = ['student' => 'Mahasiswa', 'lecturer' => 'Dosen', 'staff' => 'Pegawai'];

    protected $fillable = ['room_booking_request_id', 'user_id', 'kind'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RoomBookingRequest::class, 'room_booking_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
