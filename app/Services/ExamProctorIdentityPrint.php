<?php

namespace App\Services;

use App\Models\ExamPeriod;
use App\Models\ExamProctorProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class ExamProctorIdentityPrint
{
    public function profiles(ExamPeriod $period, Collection $assignments): Collection
    {
        return ExamProctorProfile::where('exam_period_id', $period->id)
            ->whereIn('user_id', $assignments->pluck('user_id'))
            ->get()->keyBy('user_id');
    }

    public function image(ExamProctorProfile $profile): ?array
    {
        $disk = Storage::disk('local');
        $path = $profile->photo_path;
        if (! preg_match('~^exam-proctor-ids/[A-Za-z0-9]+\.(?:jpe?g|png)$~iD', $path)
            || ! $disk->exists($path) || $disk->size($path) > 5 * 1024 * 1024) {
            return null;
        }

        $bytes = $disk->get($path);
        $size = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $size || ! in_array($size['mime'], ['image/jpeg', 'image/png'], true)
            || $size[0] * $size[1] > 24_000_000) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            return null;
        }

        if ($size['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $orientation = @exif_read_data($disk->path($path), 'IFD0')['Orientation'] ?? 1;
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($source, in_array($orientation, [2, 5, 7], true) ? IMG_FLIP_HORIZONTAL : IMG_FLIP_VERTICAL);
            }
            $angle = [3 => 180, 5 => 90, 6 => -90, 7 => -90, 8 => 90][$orientation] ?? null;
            if ($angle !== null) {
                $source = imagerotate($source, $angle, 0) ?: $source;
            }
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, 1060 / max($width, $height));
        $resized = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagefill($resized, 0, 0, imagecolorallocate($resized, 255, 255, 255));
        imagecopyresampled($resized, $source, 0, 0, 0, 0, imagesx($resized), imagesy($resized), $width, $height);

        ob_start();
        imagejpeg($resized, null, 88);
        $jpeg = ob_get_clean();
        $printScale = min(85 / $width, 54 / $height);

        return ['src' => 'data:image/jpeg;base64,'.base64_encode($jpeg),
            'width' => $width * $printScale, 'height' => $height * $printScale];
    }
}
