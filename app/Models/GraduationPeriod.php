<?php

namespace App\Models;

use App\Models\Concerns\UsesStudentSemester;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Concerns\HasPublicRouteId;
use Illuminate\Database\Eloquent\Model;

class GraduationPeriod extends Model
{
    use HasPublicRouteId;

    use UsesStudentSemester;

    protected $fillable = ['academic_period_id', 'name', 'open_at', 'close_at', 'revision_open_at', 'revision_close_at', 'is_active', 'is_revision_active', 'show_to_students', 'description'];

    protected $attributes = ['is_revision_active' => true, 'show_to_students' => false];

    protected $casts = ['open_at' => 'datetime', 'close_at' => 'datetime', 'revision_open_at' => 'datetime', 'revision_close_at' => 'datetime', 'is_active' => 'boolean', 'is_revision_active' => 'boolean', 'show_to_students' => 'boolean'];

    public function academicPeriod()
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function isOpen(): bool
    {
        return $this->is_active && $this->open_at !== null && $this->close_at !== null && now()->between($this->open_at, $this->close_at);
    }

    public function isUpcoming(): bool
    {
        return $this->is_active && $this->open_at !== null && now()->lt($this->open_at);
    }

    public function isClosed(): bool
    {
        return ! $this->is_active || $this->close_at === null || now()->gt($this->close_at);
    }

    public function revisionIsConfigured(): bool
    {
        return $this->revision_open_at !== null && $this->revision_close_at !== null;
    }

    public function revisionIsOpen(): bool
    {
        // Legacy periods have no revision window; retain the TA compatibility behavior.
        return $this->is_revision_active && (! $this->revisionIsConfigured() || now()->between($this->revision_open_at, $this->revision_close_at));
    }

    public function revisionHasExpired(): bool
    {
        return $this->revisionIsConfigured() && now()->gt($this->revision_close_at);
    }

    public function scopeVisibleToStudents(Builder $query): Builder
    {
        $at = now();

        return $query->inStudentSemester()->where('show_to_students', true)->where(function (Builder $query) use ($at) {
            $query->where('close_at', '>=', $at)->orWhere(function (Builder $query) use ($at) {
                $query->whereNotNull('revision_open_at')->whereNotNull('revision_close_at')->where('revision_close_at', '>=', $at);
            });
        })->orderBy('open_at')->orderBy('id');
    }

    public function scopeOpenForRegistration(Builder $query): Builder
    {
        return $query->inStudentSemester()->where('is_active', true)->where('open_at', '<=', now())->where('close_at', '>=', now())->orderBy('open_at')->orderBy('id');
    }

    public function scopeRevisionExpired(Builder $query): Builder
    {
        return $query->whereNotNull('revision_open_at')->whereNotNull('revision_close_at')->where('revision_close_at', '<', now());
    }

    public function executionSetting()
    {
        return $this->hasOne(GraduationExecutionSetting::class);
    }

    public function registrations()
    {
        return $this->hasMany(GraduationRegistration::class, 'graduation_period_id');
    }

    public function drafts()
    {
        return $this->hasMany(GraduationRegistrationDraft::class, 'graduation_period_id');
    }

    public static function getActivePeriod(): ?self
    {
        return static::inStudentSemester()->where('is_active', true)->orderBy('open_at')->orderBy('id')->first();
    }
}
