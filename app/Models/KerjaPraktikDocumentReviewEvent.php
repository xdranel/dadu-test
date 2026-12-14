<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KerjaPraktikDocumentReviewEvent extends Model
{
    protected $fillable = ['document_review_id', 'event_type', 'file_path', 'notes', 'user_id'];

    public function documentReview()
    {
        return $this->belongsTo(KerjaPraktikDocumentReview::class, 'document_review_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
