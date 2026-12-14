<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ExpireSidangTaRevisions extends Command
{
    protected $signature = 'sidang-ta:expire-revisions';
    protected $description = 'Perintah lama untuk penolakan otomatis yang sudah dihentikan';

    public function handle(): int
    {
        $this->info('Penolakan otomatis revisi Sidang TA telah dihentikan.');
        return self::SUCCESS;
    }
}
