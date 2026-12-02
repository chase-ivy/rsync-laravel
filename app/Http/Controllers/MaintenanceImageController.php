<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequestImage;
use App\Support\MaintenancePhotos;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MaintenanceImageController extends Controller
{
    public function show(Request $request, int $image): Response
    {
        $photo = MaintenanceRequestImage::with('maintenanceRequest.room')->findOrFail($image);
        $repair = $photo->maintenanceRequest;
        $user = $request->user();

        $isAdmin = $user && $user->role === 'admin';
        $isTenant = $user && $user->role === 'tenant' && (int) $user->user_id === (int) $repair->tenant_id;
        $isLandlord = $user && in_array($user->role, ['landlord', 'sublessor'], true) && $repair->room && (int) $repair->room->owner_id === (int) $user->user_id;

        abort_unless($isAdmin || $isTenant || $isLandlord, 403);

        $file = MaintenancePhotos::get($photo->path);
        abort_unless($file, 404);

        return response($file['body'], 200, [
            'Content-Type' => $file['type'],
            'Content-Disposition' => 'inline; filename="repair-photo-' . $photo->image_id . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
