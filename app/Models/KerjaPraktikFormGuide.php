<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class KerjaPraktikFormGuide extends Model
{
    use SoftDeletes;

    public const SLOT_PROPOSAL = 'proposal_example';
    public const SLOT_HISTORY = 'history_letter_template';
    public const SLOT_CANCELLATION = 'cancellation_template';
    public const SLOT_REJECTION = 'rejection_template';

    protected $fillable = ['slot', 'title', 'description', 'file_path', 'file_name', 'mime_type', 'link_label', 'url', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
