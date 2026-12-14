<?php

namespace App\Services;

class GraduationRevisionExpiryService
{
    // Historical reason recorded before automatic rejection was retired.
    public const NOTE = 'Ditolak otomatis karena revisi tidak dikirim sampai batas akhir verifikasi berkas pendaftaran yudisium.';

    public function run(): int
    {
        return 0;
    }

    public function expire(int $id): bool
    {
        return false;
    }
}
