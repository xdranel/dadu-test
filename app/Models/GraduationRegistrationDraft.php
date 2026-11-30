<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class GraduationRegistrationDraft extends Model
{
    use HasUuids;

    protected $fillable = ['owner_user_id', 'student_number', 'graduation_period_id', 'source_registration_id', 'source_version',
        'payload', 'version', 'reviewed_version', 'status', 'submitted_registration_id'];

    protected $attributes = ['payload' => '{}', 'version' => 1, 'status' => 'active'];

    protected $casts = ['payload' => 'array', 'version' => 'integer', 'reviewed_version' => 'integer', 'source_version' => 'integer'];

    public function period()
    {
        return $this->belongsTo(GraduationPeriod::class, 'graduation_period_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function sourceRegistration()
    {
        return $this->belongsTo(GraduationRegistration::class, 'source_registration_id');
    }

    public function submittedRegistration()
    {
        return $this->belongsTo(GraduationRegistration::class, 'submitted_registration_id');
    }

    public function documents()
    {
        return $this->hasMany(GraduationRegistrationDraftDocument::class, 'draft_id');
    }
}
