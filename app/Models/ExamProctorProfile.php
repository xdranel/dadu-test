<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExamProctorProfile extends Model
{
    protected $fillable = [
        'exam_period_id', 'user_id', 'kind', 'identity_number', 'phone', 'bank', 'account_number', 'account_holder', 'photo_path',
    ];

    protected $casts = [
        'identity_number' => 'encrypted',
        'phone' => 'encrypted',
        'bank' => 'encrypted',
        'account_number' => 'encrypted',
        'account_holder' => 'encrypted',
        'photo_path' => 'encrypted',
    ];

    protected $hidden = ['identity_number', 'phone', 'bank', 'account_number', 'account_holder', 'photo_path'];

    public function maskedAccount(): string
    {
        return '•••• '.substr($this->account_number, -4);
    }
}
