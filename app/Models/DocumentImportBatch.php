<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentImportBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'user_id',
        'mode',
        'status',
        'summary',
        'file_path',
    ];

    protected $casts = [
        'summary' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function ($batch) {
            if (empty($batch->uuid)) {
                $batch->uuid = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function getRouteKey()
    {
        if (empty($this->uuid)) {
            $this->uuid = (string) \Illuminate\Support\Str::uuid();
            $this->saveQuietly();
        }
        return $this->uuid;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        $user = auth()->user();

        // 1. Coba cari berdasarkan field eksplisit atau kolom uuid
        $targetField = $field ?? 'uuid';
        $batch = $this->where($targetField, $value)->first();
        if ($batch) {
            // Batch orang lain tidak bisa dibuka (404 identik)
            if ($user && $batch->user_id !== $user->id) {
                abort(404);
            }
            return $batch;
        }

        // 2. Jika value berupa numeric ID (tautan lama berbasis ID angka)
        if (is_numeric($value)) {
            $legacyBatch = $this->where('id', $value)->first();
            if ($legacyBatch) {
                // Tautan lama berbasis ID angka dialihkan (redirect) bila batch milik pengguna itu, selain itu 404 identik
                if ($user && $legacyBatch->user_id === $user->id) {
                    if (empty($legacyBatch->uuid)) {
                        $legacyBatch->uuid = (string) \Illuminate\Support\Str::uuid();
                        $legacyBatch->saveQuietly();
                    }
                    throw new \Illuminate\Http\Exceptions\HttpResponseException(
                        redirect()->route('documents.import.preview', $legacyBatch->uuid)
                    );
                }
                abort(404);
            }
        }

        abort(404);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(DocumentImportRow::class, 'batch_id')->orderBy('row_number');
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isStaging(): bool
    {
        return $this->status === 'staging';
    }

    public function hasErrors(): bool
    {
        return $this->rows()->where('status', 'error')->exists();
    }
}
