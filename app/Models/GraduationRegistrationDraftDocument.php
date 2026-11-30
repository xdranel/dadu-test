<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GraduationRegistrationDraftDocument extends Model
{
    protected $fillable = ['draft_id', 'document_type', 'file_name', 'file_path', 'file_size', 'file_type', 'storage_disk', 'source_document_id'];

    public function draft()
    {
        return $this->belongsTo(GraduationRegistrationDraft::class, 'draft_id');
    }

    public function sourceDocument()
    {
        return $this->belongsTo(GraduationRegistrationDocument::class, 'source_document_id');
    }
}
