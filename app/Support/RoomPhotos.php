<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Where room photos live.
 *
 * - On your computer (PHOTOS_DRIVER=local, the default): public/images, exactly like the old app.
 * - On Render (PHOTOS_DRIVER=supabase): a public Supabase Storage bucket, because Render's own
 *   disk is wiped on every deploy and restart. Talks to Supabase's Storage API over HTTPS,
 *   so no extra package is needed. Settings: config/services.php → 'photos'.
 *
 * The database only stores the file name, so switching places never touches the data.
 */
class RoomPhotos
{
    private static function onSupabase(): bool
    {
        return config('services.photos.driver') === 'supabase';
    }

    /** Web address of one photo. */
    public static function url(string $filename): string
    {
        return self::baseUrl() . '/' . rawurlencode($filename);
    }

    /** Web address of the folder (the page scripts add "/<file name>" themselves). */
    public static function baseUrl(): string
    {
        if (! self::onSupabase()) {
            return asset('images');
        }

        return rtrim((string) config('services.photos.supabase_url'), '/')
            . '/storage/v1/object/public/' . config('services.photos.bucket');
    }

    /** Longest side (px) a stored photo keeps when the server can shrink it (the browser already does, see image-shrink.js). */
    public const MAX_SIDE = 1600;

    /** Saves an uploaded photo under $name. Throws if Supabase refuses it. */
    public static function store(UploadedFile $file, string $name): void
    {
        $bytes = self::shrunk($file);

        if (! self::onSupabase()) {
            $bytes === null ? $file->move(public_path('images'), $name) : File::put(public_path('images/' . $name), $bytes);

            return;
        }

        $response = self::api()
            ->withHeaders(['x-upsert' => 'false'])
            ->withBody($bytes ?? file_get_contents($file->getRealPath()), $file->getMimeType() ?: 'application/octet-stream')
            ->post(self::objectUrl($name));

        if ($response->failed()) {
            throw new RuntimeException('Photo upload to Supabase Storage failed (HTTP ' . $response->status() . ').');
        }
    }

    /** Deletes a photo. Fine if it is already gone. Returns true if it was deleted. */
    public static function delete(string $filename): bool
    {
        if (! self::onSupabase()) {
            return File::delete(public_path('images/' . $filename));
        }

        return self::api()->delete(self::objectUrl($filename))->successful();
    }

    /**
     * The bytes to store instead of the upload, or null to keep the original file.
     *
     * - JPEG photos are ALWAYS re-encoded when GD is available, whatever their size, so camera data (EXIF: GPS
     *   position, phone model, time) never reaches storage (security review M5). The picture is turned upright
     *   first from its EXIF orientation (all 8 cases, mirrored ones too) when the exif extension is there.
     * - Other formats (PNG, WEBP) are re-encoded only when they are big (over 300 kB) and the copy is smaller.
     * - Any picture is scaled down to at most MAX_SIDE px.
     * Used for room photos, profile photos (avatars) and repair photos (MaintenancePhotos).
     */
    public static function shrunk(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();
        if (! extension_loaded('gd') || ! $path) {
            return null;
        }
        [$w, $h, $type] = @getimagesize($path) ?: [0, 0, 0];
        $isJpeg = $type === IMAGETYPE_JPEG;
        if (! $isJpeg && filesize($path) <= 300 * 1024) {
            return null;
        }
        $encode = match ($type) {
            IMAGETYPE_JPEG => fn ($im) => imagejpeg($im, null, 82),
            IMAGETYPE_PNG => fn ($im) => imagepng($im, null, 9),
            IMAGETYPE_WEBP => function_exists('imagewebp') ? fn ($im) => imagewebp($im, null, 80) : null,
            default => null,
        };
        if (! $encode || $w * $h > 16_000_000) {   // ~64 MB of memory at most
            return null;
        }
        $orientation = 1;
        if ($isJpeg && function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        }

        try {
            $im = @imagecreatefromstring((string) file_get_contents($path));
            if (! $im) {
                return null;
            }
            // EXIF orientation 1-8: rotate and/or mirror so the stored picture is upright without its EXIF.
            [$angle, $flip] = [1 => [0, null], 2 => [0, IMG_FLIP_HORIZONTAL], 3 => [180, null], 4 => [0, IMG_FLIP_VERTICAL],
                5 => [-90, IMG_FLIP_HORIZONTAL], 6 => [-90, null], 7 => [90, IMG_FLIP_HORIZONTAL], 8 => [90, null]][$orientation] ?? [0, null];
            if ($angle) {
                $im = imagerotate($im, $angle, 0);
            }
            if ($flip !== null) {
                imageflip($im, $flip);
            }
            $scale = min(1, self::MAX_SIDE / max(imagesx($im), imagesy($im)));
            if ($scale < 1) {
                $im = imagescale($im, (int) round(imagesx($im) * $scale), (int) round(imagesy($im) * $scale), IMG_BICUBIC);
            }
            imagealphablending($im, false);
            imagesavealpha($im, true);   // PNG/WEBP keep transparency
            ob_start();
            try {
                $encode($im);
            } finally {
                $bytes = (string) ob_get_clean();
            }
            if ($bytes === '') {
                return null;
            }

            // A JPEG is always replaced (that is what removes its EXIF); others only when the copy is smaller.
            return $isJpeg || strlen($bytes) < filesize($path) ? $bytes : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function objectUrl(string $name): string
    {
        return rtrim((string) config('services.photos.supabase_url'), '/')
            . '/storage/v1/object/' . config('services.photos.bucket') . '/' . rawurlencode($name);
    }

    /** HTTP client with the secret key. Old-style keys are JWTs and also go in the Authorization header. */
    private static function api(): \Illuminate\Http\Client\PendingRequest
    {
        $key = (string) config('services.photos.supabase_key');
        $client = Http::timeout(30)->withHeaders(['apikey' => $key]);

        return str_starts_with($key, 'eyJ') ? $client->withToken($key) : $client;
    }
}