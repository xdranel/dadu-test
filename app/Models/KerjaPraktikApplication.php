<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KerjaPraktikApplication extends Model
{
    protected $guarded = [];
    protected $casts = ['members' => 'array', 'documents' => 'array', 'planned_start' => 'date', 'planned_end' => 'date', 'letter_issued_at' => 'datetime'];
    public function reports() { return $this->hasMany(KerjaPraktikReport::class, 'application_id'); }
    public function histories() { return $this->hasMany(KerjaPraktikStatusHistory::class, 'application_id'); }
    public function participants() { return $this->hasMany(KerjaPraktikParticipant::class, 'application_id'); }
    public function owner() { return $this->belongsTo(User::class, 'user_id'); }
    public function period() { return $this->belongsTo(KerjaPraktikPeriod::class, 'kerja_praktik_period_id'); }
    public function documentReviews() { return $this->hasMany(KerjaPraktikDocumentReview::class, 'application_id'); }

    public function documentReviewSummary(): array
    {
        if ($this->status === 'ditolak' || $this->documentReviews->contains(fn ($review) => $review->status === 'rejected')) {
            return ['status' => 'rejected', 'label' => 'Berkas ditolak', 'class' => 'bg-rose-100 text-rose-800'];
        }
        if ($this->documentReviews->contains(fn ($review) => $review->status === 'revision_requested')) {
            return ['status' => 'revision_requested', 'label' => 'Perlu revisi', 'class' => 'bg-amber-100 text-amber-800'];
        }
        if (in_array($this->status, ['surat_diterbitkan', 'selesai'], true)) {
            return ['status' => 'verified', 'label' => 'Berkas disetujui', 'class' => 'bg-emerald-100 text-emerald-800'];
        }

        $documentKeys = collect(is_array($this->documents) ? $this->documents : [])
            ->keys()->intersect(['proposal', 'rejection_letter', 'cancellation_letter']);
        if ($documentKeys->isNotEmpty() && $documentKeys->every(fn ($key) => $this->documentReviews->firstWhere('document_key', $key)?->status === 'verified')) {
            return ['status' => 'verified', 'label' => 'Berkas disetujui', 'class' => 'bg-emerald-100 text-emerald-800'];
        }

        return ['status' => 'pending', 'label' => 'Menunggu pemeriksaan', 'class' => 'bg-slate-100 text-slate-700'];
    }
}
