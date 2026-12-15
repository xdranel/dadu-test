<?php

namespace App\Models;

use App\Models\Concerns\HasPublicRouteId;
use Illuminate\Database\Eloquent\Model;

class GraduationRegistrationDraftDocument extends Model
{
    use HasPublicRouteId;

    protected $hidden = ['file_path', 'storage_disk', 'source_document_id'];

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
