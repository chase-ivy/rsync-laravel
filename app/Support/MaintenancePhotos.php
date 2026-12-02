<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Private storage for tenant-submitted maintenance photos. */
class MaintenancePhotos
{
    private const LOCAL_FOLDER = 'maintenance';

    public static function store(UploadedFile $file, string $name): void
    {
        if (config('services.photos.driver') !== 'supabase') {
            Storage::disk('local')->putFileAs(self::LOCAL_FOLDER, $file, $name);

            return;
        }

        $response = self::api()
            ->withHeaders(['x-upsert' => 'false'])
            ->withBody(file_get_contents($file->getRealPath()), $file->getMimeType() ?: 'application/octet-stream')
            ->post(self::objectUrl($name));

        if ($response->failed()) {
            throw new RuntimeException('The repair photo could not be uploaded to private storage.');
        }
    }

    public static function get(string $name): ?array
    {
        if (config('services.photos.driver') !== 'supabase') {
            $path = self::LOCAL_FOLDER . '/' . $name;
            if (! Storage::disk('local')->exists($path)) {
                return null;
            }

            return [
                'body' => Storage::disk('local')->get($path),
                'type' => Storage::disk('local')->mimeType($path) ?: 'application/octet-stream',
            ];
        }

        $response = self::api()->get(self::objectUrl($name));
        if ($response->failed()) {
            return null;
        }

        return [
            'body' => $response->body(),
            'type' => $response->header('Content-Type') ?: 'application/octet-stream',
        ];
    }

    public static function delete(string $name): void
    {
        if (config('services.photos.driver') !== 'supabase') {
            Storage::disk('local')->delete(self::LOCAL_FOLDER . '/' . $name);

            return;
        }

        self::api()->delete(self::objectUrl($name));
    }

    private static function objectUrl(string $name): string
    {
        return rtrim((string) config('services.photos.supabase_url'), '/')
            . '/storage/v1/object/' . config('services.photos.private_bucket') . '/' . rawurlencode($name);
    }

    private static function api(): \Illuminate\Http\Client\PendingRequest
    {
        $key = (string) config('services.photos.supabase_key');
        $client = Http::timeout(30)->withHeaders(['apikey' => $key]);

        return str_starts_with($key, 'eyJ') ? $client->withToken($key) : $client;
    }
}
