<?php

namespace App\Console\Commands;

use App\Models\GraduationRegistrationDocument;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PrivatizeGraduationDocuments extends Command
{
    protected $signature = 'graduation:privatize-legacy-documents';

    protected $description = 'Pindahkan lampiran Yudisium lama dari penyimpanan publik ke penyimpanan privat';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $moved = 0;
        $failed = 0;

        foreach ($public->allFiles('graduation_documents') as $path) {
            try {
                $this->copyVerified($public, $private, $path);
                GraduationRegistrationDocument::where('file_path', $path)->where('storage_disk', 'public')
                    ->update(['storage_disk' => 'local']);

                if (! $public->delete($path) || $public->exists($path)) {
                    throw new RuntimeException('Salinan publik gagal dihapus.');
                }

                $moved++;
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $this->info("Lampiran dipindahkan: {$moved}. Gagal: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function copyVerified(FilesystemAdapter $public, FilesystemAdapter $private, string $path): void
    {
        $options = ['checksum_algo' => 'sha256'];
        $checksum = $public->checksum($path, $options);
        if ($checksum === false) {
            throw new RuntimeException('Checksum lampiran publik gagal dibaca.');
        }

        if ($private->exists($path)) {
            if ($private->checksum($path, $options) !== $checksum) {
                throw new RuntimeException('Lampiran privat yang sudah ada berbeda dari salinan publik.');
            }

            return;
        }

        $temporary = 'graduation_documents/.transfer-'.Str::random(40);
        $stream = $public->readStream($path);
        if (! is_resource($stream)) {
            throw new RuntimeException('Lampiran publik gagal dibuka.');
        }

        try {
            if (! $private->put($temporary, $stream)
                || $private->checksum($temporary, $options) !== $checksum
                || ! $private->move($temporary, $path)) {
                throw new RuntimeException('Salinan lampiran privat gagal disimpan atau diverifikasi.');
            }
        } finally {
            fclose($stream);
            $private->delete($temporary);
        }
    }
}
