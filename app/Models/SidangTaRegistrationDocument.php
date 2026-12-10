<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SidangTaRegistrationDocument extends Model
{
    use \App\Models\Concerns\HasSidangTaPublicId;

    public const PAYMENT_DEFERRED = 'payment_deferred';

    public const REVIEW_LABELS = [
        'pending' => 'Menunggu verifikasi',
        'verified' => 'Terverifikasi',
        'rejected' => 'Perlu perbaikan',
        self::PAYMENT_DEFERRED => 'Pending pembayaran wisuda',
    ];

    protected $fillable = [
        'sidang_ta_registration_id', 'document_type', 'file_name', 'file_path',
        'file_size', 'file_type', 'status', 'notes', 'payment_deferred_at',
    ];

    protected $casts = ['file_size' => 'integer', 'payment_deferred_at' => 'datetime'];

    public function reviewStatus(): string
    {
        return $this->status === 'pending'
            && $this->document_type === \App\Support\SidangTaMeetRequirements::PAYMENT_PROOF
            && $this->payment_deferred_at !== null ? self::PAYMENT_DEFERRED : $this->status;
    }

    public function acceptedForSidangTa(): bool
    {
        return in_array($this->reviewStatus(), ['verified', self::PAYMENT_DEFERRED], true);
    }

    public function registration()
    {
        return $this->belongsTo(SidangTaRegistration::class, 'sidang_ta_registration_id');
    }
}
