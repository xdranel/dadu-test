<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KerjaPraktikDocumentReview extends Model
{
    protected $fillable = ['application_id', 'document_key', 'status', 'notes', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['reviewed_at' => 'datetime'];

    public function application()
    {
        return $this->belongsTo(KerjaPraktikApplication::class, 'application_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function events()
    {
        return $this->hasMany(KerjaPraktikDocumentReviewEvent::class, 'document_review_id')->orderBy('created_at')->orderBy('id');
    }
}
