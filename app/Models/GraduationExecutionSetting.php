<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class GraduationExecutionSetting extends Model
{
    protected $fillable = ['start_at', 'end_at', 'is_active'];

    protected $casts = ['start_at' => 'datetime', 'end_at' => 'datetime', 'is_active' => 'boolean'];

    public function period()
    {
        return $this->belongsTo(GraduationPeriod::class, 'graduation_period_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('start_at', '<=', now())->where('end_at', '>=', now());
    }
}
