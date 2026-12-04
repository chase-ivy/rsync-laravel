<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Serve maintenance photos from private storage only to the reporting tenant, room owner, or an admin. */
class MaintenancePhotoController extends Controller
{
    public function show(Request $request, int $requestId): StreamedResponse
    {
        $repair = MaintenanceRequest::with('room:room_id,owner_id')->findOrFail($requestId);
        $user = $request->user();
        $isTenant = (int) $repair->tenant_id === (int) $user->user_id;
        $isLandlord = (int) ($repair->room?->owner_id ?? 0) === (int) $user->user_id;
        abort_unless($user->role === 'admin' || $isTenant || $isLandlord, 403);
        abort_unless($repair->photo_path && Storage::disk('local')->exists($repair->photo_path), 404);

        return Storage::disk('local')->response($repair->photo_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
