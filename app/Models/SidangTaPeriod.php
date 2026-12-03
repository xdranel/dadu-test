<?php

namespace App\Models;

use App\Models\Concerns\UsesStudentSemester;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SidangTaPeriod extends Model
{
    use UsesStudentSemester;

    use \App\Models\Concerns\HasSidangTaPublicId;

    protected $fillable = ['academic_period_id', 'name', 'open_at', 'close_at', 'revision_open_at', 'revision_close_at', 'is_active', 'is_revision_active', 'show_to_students', 'description'];

    protected $attributes = ['is_revision_active' => true, 'show_to_students' => false];

    protected $casts = [
        'open_at' => 'datetime',
        'close_at' => 'datetime',
        'revision_open_at' => 'datetime',
        'revision_close_at' => 'datetime',
        'is_active' => 'boolean',
        'is_revision_active' => 'boolean',
        'show_to_students' => 'boolean',
    ];

    public function academicPeriod()
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function executionSetting()
    {
        return $this->hasOne(SidangTaExecutionSetting::class, 'sidang_ta_period_id');
    }

    public function isOpen(): bool
    {
        return $this->is_active && now()->between($this->open_at, $this->close_at);
    }

    public function schedulesAreClosed(): bool
    {
        $registrationAvailable = $this->is_active && $this->close_at && ! now()->gt($this->close_at);
        $revisionAvailable = $this->is_revision_active
            && (! $this->revisionIsConfigured() || ! now()->gt($this->revision_close_at));

        return ! $registrationAvailable && ! $revisionAvailable;
    }

    public function revisionIsConfigured(): bool
    {
        return $this->revision_open_at !== null && $this->revision_close_at !== null;
    }

    public function revisionIsOpen(): bool
    {
        return $this->is_revision_active && (! $this->revisionIsConfigured() || now()->between($this->revision_open_at, $this->revision_close_at));
    }

    public function revisionHasExpired(): bool
    {
        return $this->revisionIsConfigured() && now()->greaterThan($this->revision_close_at);
    }

    public function scopeVisibleToStudents(Builder $query): Builder
    {
        $at = now();

        // Incomplete legacy verification dates cannot keep a closed card on screen forever.
        return $query->inStudentSemester()->where('show_to_students', true)->where(function (Builder $query) use ($at) {
            $query->where('close_at', '>=', $at)->orWhere(function (Builder $query) use ($at) {
                $query->whereNotNull('revision_open_at')->whereNotNull('revision_close_at')
                    ->where('revision_close_at', '>=', $at);
            });
        })->orderBy('open_at')->orderBy('id');
    }

    public function scopeRevisionExpired(Builder $query): Builder
    {
        return $query->whereNotNull('revision_open_at')->whereNotNull('revision_close_at')
            ->where('revision_close_at', '<', now());
    }

    public function registrations()
    {
        return $this->hasMany(SidangTaRegistration::class, 'sidang_ta_period_id');
    }

    public static function active(): ?self
    {
        return static::where('is_active', true)->first();
    }

    public function scopeOpenForRegistration(Builder $query): Builder
    {
        $at = now();

        return $query->inStudentSemester()
            ->where('is_active', true)
            ->where('open_at', '<=', $at)
            ->where('close_at', '>=', $at)
            ->orderBy('open_at')
            ->orderBy('id');
    }

    public function drafts()
    {
        return $this->hasMany(SidangTaRegistrationDraft::class, 'sidang_ta_period_id');
    }
}
