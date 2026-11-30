<?php

namespace App\Models\Concerns;

use App\Enums\AccessGroup;

trait HasVisibility
{
    /**
     * Kategori akses (AccessGroup) yang berlaku untuk model ini, atau null
     * jika belum ada (data lama) sehingga jatuh ke visibilitas legacy.
     */
    protected function resolvedAccessGroup(): ?AccessGroup
    {
        $ag = $this->getAttribute('access_group');

        if ($ag instanceof AccessGroup) {
            return $ag;
        }

        return $ag ? AccessGroup::tryFrom((string) $ag) : null;
    }

    public function getVisibilityMetaAttribute(): array
    {
        $meta = config('documents.visibility.' . $this->visibility)
            ?? config('documents.visibility.publik');

        // Prioritaskan access_group (sumber kebenaran: mengikuti folder)
        if ($ag = $this->resolvedAccessGroup()) {
            $meta['label'] = $ag->label();
            $meta['badge'] = $ag->badge();
            $meta['icon']  = match ($ag) {
                AccessGroup::DOSEN_STAF => 'stafVisibility.svg',
                AccessGroup::AKADEMIK   => 'privateVisibility.svg',
                default                 => 'publicVisibility.svg',
            };
        }

        return $meta;
    }

    public function getVisibilityLabelAttribute(): string
    {
        return $this->visibility_meta['label'] ?? ucfirst((string) $this->visibility);
    }

    public function getVisibilityBadgeAttribute(): string
    {
        return $this->visibility_meta['badge'] ?? 'bg-slate-50 text-slate-700 border border-slate-200/60';
    }

    public function getVisibilityIconUrlAttribute(): string
    {
        return asset(config('documents.asset_dir') . '/' . ($this->visibility_meta['icon'] ?? 'publicVisibility.svg'));
    }

    public function setVisibilityAttribute($value): void
    {
        $val = strtolower((string) $value);
        $allowed = array_keys(config('documents.visibility', []));

        if (in_array($val, $allowed, true)) {
            $this->attributes['visibility'] = $val;
        } elseif (in_array($val, ['pegawai', 'dosen'])) {
            $this->attributes['visibility'] = 'internal';
        } elseif ($val === 'privat') {
            $this->attributes['visibility'] = 'private';
        } else {
            $this->attributes['visibility'] = 'publik';
        }
    }
}
