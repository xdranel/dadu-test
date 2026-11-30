<?php

namespace App\Console\Commands;

use App\Services\GraduationDraftCleanupService;
use App\Services\GraduationRevisionExpiryService;
use Illuminate\Console\Command;

class CleanupExpiredGraduationDrafts extends Command
{
    protected $signature = 'graduation:cleanup-expired-drafts';

    protected $description = 'Hapus draft Yudisium kedaluwarsa dan tolak revisi yang melewati tenggat';

    public function handle(GraduationDraftCleanupService $cleanup, GraduationRevisionExpiryService $expiry): int
    {
        $deleted = $cleanup->cleanup();
        $expired = $expiry->run();
        $this->info('Draft Yudisium kedaluwarsa dihapus: '.$deleted.'.');
        $this->info('Pengajuan revisi Yudisium ditolak otomatis: '.$expired.'.');

        return self::SUCCESS;
    }
}
