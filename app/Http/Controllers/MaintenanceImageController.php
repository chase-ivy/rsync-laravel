<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequestImage;
use App\Support\MaintenancePhotos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /maintenance-images/{image}: one repair photo. Only three kinds of people may see it:
 * the tenant who sent the request and the landlord who owns the room. Admins do not (Phase A: need-to-know). Everyone else gets 404
 * (not 403), so photo numbers can't be probed.
 */
class MaintenanceImageController extends Controller
{
    /** Only these types are ever stored (TenantRequestController checks them). */
    private const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function show(Request $request, int $image): Response
    {
        $photo = MaintenanceRequestImage::with('maintenanceRequest.room:room_id,owner_id')->find($image);
        $repair = $photo?->maintenanceRequest;
        $user = $request->user();

        $allowed = $repair && (
            ($user->role === 'tenant' && (int) $repair->tenant_id === (int) $user->user_id)
            || ($user->isOwner() && $repair->room && (int) $repair->room->owner_id === (int) $user->user_id)
        );
        abort_unless($allowed, 404);

        $file = MaintenancePhotos::get($photo->filename);
        abort_unless($file, 404);

        return response($file['body'], 200, [
            'Content-Type' => in_array($photo->mime_type, self::TYPES, true) ? $photo->mime_type : 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="repair-photo-' . $photo->image_id . '"',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
