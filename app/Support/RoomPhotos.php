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
     * A smaller copy of a big photo (at most MAX_SIDE px, same format), or null to keep the original:
     * no GD, a small or odd file, a rotated JPEG we cannot turn upright (no exif extension), or any error.
     */
    private static function shrunk(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();
        if (! extension_loaded('gd') || ! $path || filesize($path) <= 300 * 1024) {
            return null;
        }
        [$w, $h, $type] = @getimagesize($path) ?: [0, 0, 0];
        $encode = match ($type) {
            IMAGETYPE_JPEG => fn ($im) => imagejpeg($im, null, 80),
            IMAGETYPE_PNG => fn ($im) => imagepng($im, null, 9),
            IMAGETYPE_WEBP => function_exists('imagewebp') ? fn ($im) => imagewebp($im, null, 80) : null,
            default => null,
        };
        if (! $encode || $w * $h > 16_000_000) {   // ~64 MB of memory at most
            return null;
        }
        $orientation = 1;
        if ($type === IMAGETYPE_JPEG) {
            if (! function_exists('exif_read_data')) {
                return null;   // can't tell whether the photo is rotated; GD would drop that information
            }
            $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        }
        $angle = [1 => 0, 3 => 180, 6 => -90, 8 => 90][$orientation] ?? null;   // mirrored photos: keep the original

        try {
            $im = $angle === null ? false : @imagecreatefromstring((string) file_get_contents($path));
            if (! $im) {
                return null;
            }
            if ($angle) {
                $im = imagerotate($im, $angle, 0);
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

            return $bytes !== '' && strlen($bytes) < filesize($path) ? $bytes : null;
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