<?php

namespace App\Support;

use App\Models\ApplicationMessage;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceRequestImage;
use App\Models\Review;
use App\Models\RoomApplication;
use App\Models\RoomInquiry;
use App\Models\Subscription;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Carries out an approved account deletion request (Data Privacy Act, right to erasure), kept safe and simple:
 *
 * - Refused while the person still has a running contract (as tenant or as landlord): the other side still needs it.
 * - Personal fields are cleared: name becomes "Deleted user #id", the email a dead address, password and login
 *   cookie replaced, phone, birthday, social link and emergency contact emptied. The account is closed for good.
 * - Private files are deleted: valid ID, landlord documents, profile photo, repair photos.
 * - Removed: open applications (cancelled, note cleared), questions sent to landlords, the bell's notices, sessions.
 * - Kept, with the name replaced: contracts, payments, bills and repair requests (the landlord needs them as records,
 *   see the retention table on /privacy), messages in a contract's chat, reports. Reviews are hidden.
 * Returns null when done, otherwise the reason it could not be done.
 */
class AccountEraser
{
    public static function erase(User $user): ?string
    {
        if ($user->role === 'admin') {
            return 'Admin accounts are not deleted this way.';
        }
        if ($user->anonymised_at) {
            return 'This account was already deleted.';
        }
        $activeAsTenant = Tenancy::where('user_id', $user->user_id)->where('status', 'Active')->exists();
        $activeAsOwner = Tenancy::where('status', 'Active')->whereHas('room', fn ($q) => $q->where('owner_id', $user->user_id))->exists();
        if ($activeAsTenant || $activeAsOwner) {
            return 'They still have a running contract. It has to end first, so the other side keeps their records.';
        }

        $files = ['private' => [], 'public' => [], 'repairs' => []];
        foreach (array_merge(['valid_id'], array_keys(User::OWNER_DOCUMENTS)) as $col) {
            if ($user->{$col}) {
                $files['private'][] = $user->{$col};
            }
        }
        if ($user->profile_photo) {
            $files['public'][] = $user->profile_photo;
        }

        DB::transaction(function () use ($user, &$files) {
            $id = (int) $user->user_id;
            $clear = [
                'name' => 'Deleted user #' . $id,
                'email' => 'deleted-' . $id . '-' . Str::lower(Str::random(8)) . '@deleted.invalid',
                'password' => bcrypt(Str::random(40)),
                'remember_token' => null,
                'age' => null, 'birthday' => null, 'contact_number' => null, 'social_media_url' => null,
                'emergency_contact_name' => null, 'emergency_contact_relationship' => null, 'emergency_contact_number' => null,
                'profile_photo' => null, 'valid_id' => null, 'valid_id_uploaded_at' => null,
                'anonymised_at' => now(),
                'account_suspended_at' => now(),
                'account_suspension_reason' => 'Account deleted on request.',
                'verified' => false,
            ];
            foreach (array_keys(User::OWNER_DOCUMENTS) as $doc) {
                $clear[$doc] = null;
                $clear[$doc . '_uploaded_at'] = null;
            }
            $user->forceFill($clear)->save();

            // Open applications are cancelled and their notes cleared; chats about applications that never became a
            // contract are removed (contract chats stay, they are part of the landlord's records).
            $appIds = RoomApplication::where('user_id', $id)->pluck('application_id');
            RoomApplication::whereIn('application_id', $appIds)->whereIn('status', RoomApplication::ACTIVE)->update(['status' => 'Cancelled']);
            RoomApplication::whereIn('application_id', $appIds)->update(['note' => null]);
            $contractApps = Tenancy::whereIn('application_id', $appIds)->pluck('application_id');
            ApplicationMessage::whereIn('application_id', $appIds->diff($contractApps))->whereNull('tenancy_id')->delete();

            RoomInquiry::where('user_id', $id)->delete();
            Review::where('user_id', $id)->whereNull('hidden_at')->update(['hidden_at' => now()]);
            DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $id)->delete();
            if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $id)->delete();   // also closed by EnsureAccountActive (suspended)
            }
            Subscription::where('user_id', $id)->where('status', Subscription::ACTIVE)->update(['status' => Subscription::CANCELLED, 'cancelled_at' => now(), 'ends_at' => now()]);

            // Repair photos taken inside the room: the files go, the request text stays for the landlord's record.
            $requestIds = MaintenanceRequest::where('tenant_id', $id)->pluck('request_id');
            $images = MaintenanceRequestImage::whereIn('request_id', $requestIds)->get(['image_id', 'filename']);
            $files['repairs'] = $images->pluck('filename')->all();
            MaintenanceRequestImage::whereIn('image_id', $images->pluck('image_id'))->delete();
        });

        // Files last: a storage error is logged and never undoes the anonymising.
        foreach ([['private', [PrivateFiles::class, 'delete']], ['public', [RoomPhotos::class, 'delete']], ['repairs', [MaintenancePhotos::class, 'delete']]] as [$kind, $deleter]) {
            foreach ($files[$kind] as $name) {
                try {
                    $deleter($name);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
        RoomFilters::forgetListed();

        return null;
    }
}
