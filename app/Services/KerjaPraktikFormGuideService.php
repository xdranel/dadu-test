<?php

namespace App\Services;

use App\Models\KerjaPraktikFormGuide;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use League\Flysystem\UnableToWriteFile;
use Throwable;

class KerjaPraktikFormGuideService
{
    public function save(KerjaPraktikFormGuide $guide, array $attributes, ?UploadedFile $file = null): KerjaPraktikFormGuide
    {
        return DB::transaction(function () use ($guide, $attributes, $file) {
            if ($guide->exists) $guide = KerjaPraktikFormGuide::whereKey($guide->id)->lockForUpdate()->firstOrFail();
            $oldPath = $guide->file_path;
            if ($file) {
                try {
                    $path = $file->store('kerja-praktik/form-guides', 'local');
                    if (! $path) throw UnableToWriteFile::atLocation('kerja-praktik/form-guides', 'Storage returned false.');
                } catch (FilesystemException $exception) {
                    Log::warning('Penyimpanan panduan Kerja Praktik gagal.', ['exception' => $exception::class, 'error' => $exception->getMessage()]);
                    throw ValidationException::withMessages(['file' => 'Berkas panduan gagal disimpan. Hubungi administrator.']);
                }
                DB::afterRollBack(fn () => $this->removeFile($path));
                $attributes = array_replace($attributes, ['file_path' => $path, 'file_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType()]);
            }
            $guide->fill($attributes)->save();
            if ($file && $oldPath) DB::afterCommit(fn () => $this->removeFile($oldPath));
            return $guide;
        });
    }

    public function delete(KerjaPraktikFormGuide $guide): void
    {
        DB::transaction(function () use ($guide) {
            $guide = KerjaPraktikFormGuide::whereKey($guide->id)->lockForUpdate()->firstOrFail();
            $path = $guide->file_path;
            $guide->delete();
            if ($path) DB::afterCommit(fn () => $this->removeFile($path));
        });
    }

    private function removeFile(string $path): void
    {
        try {
            if (! Storage::disk('local')->delete($path)) Log::warning('Berkas panduan KP gagal dihapus.', ['path' => $path]);
        } catch (Throwable $exception) {
            Log::warning('Berkas panduan KP gagal dihapus.', ['path' => $path, 'error' => $exception->getMessage()]);
        }
    }
}
