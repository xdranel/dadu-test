<?php

namespace App\Console\Commands;

use App\Services\GraduationDraftCleanupService;
use Illuminate\Console\Command;

class CleanupExpiredGraduationDrafts extends Command
{
    protected $signature = 'graduation:cleanup-expired-drafts';

    protected $description = 'Hapus draft Yudisium kedaluwarsa';

    public function handle(GraduationDraftCleanupService $cleanup): int
    {
        $deleted = $cleanup->cleanup();
        $this->info('Draft Yudisium kedaluwarsa dihapus: '.$deleted.'.');

        return self::SUCCESS;
    }
}
