<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * A phone photo made small enough to store and to load on a slow connection.
 *
 * A camera photo is often 3 to 6 MB and 4000 pixels wide. Supabase refused
 * those with a 400 (its bucket has a size limit), and they are slow to
 * upload and to show on a church's poor Wi-Fi. This turns one into a JPEG
 * at most MAX_SIDE pixels on its longest side, turned upright as the camera
 * meant it, usually a few hundred KB.
 *
 * Without GD (it ships with PHP on most hosts) the file is used as it is.
 */
class PhotoShrink
{
    public const MAX_SIDE = 1600;

    public const QUALITY = 82;

    public static function forUpload(UploadedFile $file): UploadedFile
    {
        if (! function_exists('imagecreatefromstring')) {
            return $file;
        }

        $data = @file_get_contents($file->getRealPath());
        $src = $data !== false ? @imagecreatefromstring($data) : false;
        if (! $src) {
            return $file;
        }

        $src = self::upright($src, $file);
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        // A PNG with transparency gets a white background rather than black.
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $path = tempnam(sys_get_temp_dir(), 'giya-photo-');
        $ok = imagejpeg($out, $path, self::QUALITY);
        imagedestroy($src);
        imagedestroy($out);

        if (! $ok || filesize($path) === 0) {
            @unlink($path);

            return $file;
        }

        return new UploadedFile($path, pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME).'.jpg', 'image/jpeg', null, true);
    }

    /** A phone stores "rotate me" in EXIF rather than turning the pixels. */
    private static function upright(\GdImage $img, UploadedFile $file): \GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            return $img;
        }

        $orientation = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);
        $angle = match ($orientation) { 3 => 180, 6 => -90, 8 => 90, default => 0 };

        return $angle ? (imagerotate($img, $angle, 0) ?: $img) : $img;
    }
}
