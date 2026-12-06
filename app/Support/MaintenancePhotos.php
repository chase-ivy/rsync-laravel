<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Photos tenants attach to repair requests. PRIVATE, like business permits (PrivateFiles): never a public address.
 * They are only shown through MaintenanceImageController, to the request's tenant and the room's landlord.
 *
 * - On your computer (PHOTOS_DRIVER=local): storage/app/private/repairs (not reachable from the web).
 * - On Render (PHOTOS_DRIVER=supabase): the PRIVATE Supabase bucket (SUPABASE_PRIVATE_BUCKET, default "documents"),
 *   in its "repairs/" folder, read with the secret key. Render's own disk is wiped on every deploy.
 *
 * Big photos are made smaller first when the server can (RoomPhotos::shrunk; the browser already does, image-shrink.js).
 */
class MaintenancePhotos
{
    /** The folder in the private storage (ChecklistPhotos uses its own). */
    protected static function folder(): string
    {
        return 'repairs';
    }

    private static function onSupabase(): bool
    {
        return config('services.photos.driver') === 'supabase';
    }

    /** Saves an uploaded photo under $name. Throws if it cannot be saved. */
    public static function store(UploadedFile $file, string $name): void
    {
        $bytes = RoomPhotos::shrunk($file) ?? (string) file_get_contents($file->getRealPath());

        if (! self::onSupabase()) {
            if (! Storage::disk('local')->put(static::folder() . '/' . $name, $bytes)) {
                throw new RuntimeException('The repair photo could not be saved.');
            }

            return;
        }

        $response = self::api()
            ->withHeaders(['x-upsert' => 'false'])
            ->withBody($bytes, $file->getMimeType() ?: 'application/octet-stream')
            ->post(static::objectUrl($name));

        if ($response->failed()) {
            throw new RuntimeException('Upload of a repair photo to the private Supabase bucket failed (HTTP ' . $response->status() . ').');
        }
    }

    /** The photo's bytes and type, or null if it is missing. */
    public static function get(string $name): ?array
    {
        if (! self::onSupabase()) {
            $path = static::folder() . '/' . $name;
            if (! Storage::disk('local')->exists($path)) {
                return null;
            }

            return ['body' => Storage::disk('local')->get($path), 'type' => Storage::disk('local')->mimeType($path) ?: 'application/octet-stream'];
        }

        $response = self::api()->get(static::objectUrl($name));
        if ($response->failed()) {
            return null;
        }

        return ['body' => $response->body(), 'type' => $response->header('Content-Type') ?: 'application/octet-stream'];
    }

    /** Deletes a photo. Fine if it is already gone; never throws. */
    public static function delete(string $name): void
    {
        try {
            if (! self::onSupabase()) {
                Storage::disk('local')->delete(static::folder() . '/' . $name);

                return;
            }
            self::api()->delete(static::objectUrl($name));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected static function objectUrl(string $name): string
    {
        return rtrim((string) config('services.photos.supabase_url'), '/')
            . '/storage/v1/object/' . config('services.photos.private_bucket') . '/' . static::folder() . '/' . rawurlencode($name);
    }

    /** HTTP client with the secret key. Old-style keys are JWTs and also go in the Authorization header. */
    private static function api(): \Illuminate\Http\Client\PendingRequest
    {
        $key = (string) config('services.photos.supabase_key');
        $client = Http::timeout(30)->withHeaders(['apikey' => $key]);

        return str_starts_with($key, 'eyJ') ? $client->withToken($key) : $client;
    }
}
