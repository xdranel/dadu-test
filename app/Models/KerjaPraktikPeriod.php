<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KerjaPraktikPeriod extends Model
{
    protected $fillable = [
        'name', 'application_open_at', 'application_close_at', 'krs_at',
        'verification_open_at', 'verification_close_at', 'application_enabled',
        'verification_enabled', 'is_active', 'description',
    ];

    protected $casts = [
        'application_open_at' => 'datetime',
        'application_close_at' => 'datetime',
        'krs_at' => 'datetime',
        'verification_open_at' => 'datetime',
        'verification_close_at' => 'datetime',
        'application_enabled' => 'boolean',
        'verification_enabled' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function applications()
    {
        return $this->hasMany(KerjaPraktikApplication::class, 'kerja_praktik_period_id');
    }

    public function scopeInPeriodOrder($query)
    {
        return $query->orderByDesc('application_open_at')->orderByDesc('id');
    }

    public function applicationDeadline()
    {
        $deadline = $this->krs_at->copy()->subWeek();
        return $this->application_close_at->lt($deadline) ? $this->application_close_at->copy() : $deadline;
    }

    public function acceptsApplications(): bool
    {
        $now = now();
        return $this->is_active
            && $this->application_enabled
            && $now->gte($this->application_open_at)
            && $now->lte($this->applicationDeadline());
    }

    public function applicationStatus(): string
    {
        if (! $this->is_active || ! $this->application_enabled) return 'Tidak aktif';
        if (now()->lt($this->application_open_at)) return 'Belum dibuka';
        if (now()->gt($this->applicationDeadline())) return 'Ditutup';
        return 'Aktif';
    }

    public function verificationStatus(): string
    {
        return $this->scheduleStatus($this->verification_enabled, $this->verification_open_at, $this->verification_close_at);
    }

    private function scheduleStatus(bool $enabled, $opensAt, $closesAt): string
    {
        if (! $enabled) return 'Tidak aktif';
        if (now()->lt($opensAt)) return 'Belum dibuka';
        if (now()->gt($closesAt)) return 'Ditutup';
        return 'Aktif';
    }
}
