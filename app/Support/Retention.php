<?php

namespace App\Support;

use App\Models\ApplicationMessage;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceRequestImage;
use App\Models\MoveInChecklist;
use App\Models\MoveInChecklistPhoto;
use App\Models\PasswordReset;
use App\Models\RoomApplication;
use App\Models\RoomInquiry;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Retention rules from the Privacy notice (/privacy, "How long we keep it") that the daily job carries out
 * (BillReminders::run, so also POST /cron/bills and `php artisan bills:remind`). Never throws.
 *
 * Phase B adds the two rules Phase A left open:
 * - Valid IDs: deleted 30 days after the tenant's last application or contract ended (never while an application is
 *   open or a contract runs). "Ended" is taken as late as the data allows: the latest of the upload, the last
 *   application and the last contract's end, so an ID is never deleted early.
 * - Contract records: 5 years after a contract ended they are anonymised. A contract that payments, bills or money
 *   records still point to stays as a row (the landlord's tax records) with its personal parts removed: the messages,
 *   the move-in checklist and its photos, repair photos, the IP address and browser of the acceptance and the free-text
 *   ending reason. A contract nothing points to is deleted.
 */
class Retention
{
    public const VALID_ID_DAYS = 30;

    public const CONTRACT_YEARS = 5;

    /** @return array{reset_codes: int, read_notices: int, inquiries: int, valid_ids: int, contracts_anonymised: int, contracts_deleted: int} */
    public static function purge(): array
    {
        $done = ['reset_codes' => 0, 'read_notices' => 0, 'inquiries' => 0, 'valid_ids' => 0, 'contracts_anonymised' => 0, 'contracts_deleted' => 0];
        try {
            // Reset codes: used or expired ones, after a day.
            $done['reset_codes'] = PasswordReset::where(fn ($q) => $q->where('used', true)->orWhere('expires_at', '<', now()))
                ->where('created_at', '<', now()->subDay())->delete();
            // The bell: notices already read, after 6 months.
            $done['read_notices'] = DB::table('notifications')->whereNotNull('read_at')->where('read_at', '<', now()->subMonths(6))->delete();
            // Questions sent from a room page, after 12 months.
            $done['inquiries'] = RoomInquiry::where('created_at', '<', now()->subMonths(12))->delete();
        } catch (\Throwable $e) {
            report($e);
        }
        try {
            $done['valid_ids'] = self::validIds();
        } catch (\Throwable $e) {
            report($e);
        }
        try {
            [$done['contracts_anonymised'], $done['contracts_deleted']] = self::oldContracts();
        } catch (\Throwable $e) {
            report($e);
        }

        return $done;
    }

    /** Valid IDs of tenants with nothing open whose last application or contract ended 30+ days ago. */
    public static function validIds(): int
    {
        $cutoff = now()->subDays(self::VALID_ID_DAYS);
        $count = 0;
        User::query()
            ->whereNotNull('valid_id')
            ->whereNull('anonymised_at')
            // Nothing open: no running contract and no open application.
            ->whereDoesntHave('tenancies', fn ($q) => $q->where('status', 'Active'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('applications')
                ->whereColumn('applications.user_id', 'users.user_id')
                ->whereIn('applications.status', RoomApplication::ACTIVE))
            ->orderBy('user_id')
            ->chunkById(200, function ($users) use ($cutoff, &$count) {
                foreach ($users as $user) {
                    $last = collect([
                        $user->valid_id_uploaded_at ? Carbon::parse($user->valid_id_uploaded_at) : null,
                        ($a = RoomApplication::where('user_id', $user->user_id)->max('applied_at')) ? Carbon::parse($a) : null,
                        ($e = Tenancy::where('user_id', $user->user_id)->max('end_date')) ? Carbon::parse($e)->endOfDay() : null,
                        ($t = Tenancy::where('user_id', $user->user_id)->max('terminated_at')) ? Carbon::parse($t) : null,
                    ])->filter()->max();
                    if ($last && $last->gt($cutoff)) {
                        continue;   // something ended (or was sent) less than 30 days ago
                    }
                    $file = $user->valid_id;
                    $user->forceFill(['valid_id' => null, 'valid_id_uploaded_at' => null])->save();
                    try {
                        PrivateFiles::delete($file);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                    $count++;
                }
            }, 'user_id');

        return $count;
    }

    /** @return array{0: int, 1: int} [anonymised, deleted] contracts that ended 5+ years ago. */
    public static function oldContracts(): array
    {
        $cutoff = now()->subYears(self::CONTRACT_YEARS)->toDateString();
        $anon = 0;
        $deleted = 0;
        Tenancy::where('status', '!=', 'Active')
            ->where('end_date', '<', $cutoff)
            ->whereNull('records_anonymised_at')
            ->orderBy('tenant_id')
            ->chunkById(100, function ($contracts) use (&$anon, &$deleted) {
                foreach ($contracts as $t) {
                    $files = ['checklist' => [], 'repairs' => []];
                    $gone = DB::transaction(function () use ($t, &$files) {
                        // Messages of the stay (their reports go with them).
                        ApplicationMessage::where('tenancy_id', $t->tenant_id)->delete();
                        // Move-in checklist and its photos.
                        $list = MoveInChecklist::where('tenancy_id', $t->tenant_id)->first();
                        if ($list) {
                            $photos = MoveInChecklistPhoto::whereIn('item_id', $list->items()->select('id'))->get(['id', 'filename']);
                            $files['checklist'] = $photos->pluck('filename')->all();
                            $list->delete();   // items and photo rows cascade
                        }
                        // Repair photos the tenant took in that room during the stay (the request text stays as a record).
                        $requests = MaintenanceRequest::where('tenant_id', $t->user_id)->where('room_id', $t->room_id)
                            ->where(fn ($q) => $q->whereNull('submitted_at')->orWhere('submitted_at', '<=', Carbon::parse($t->end_date)->endOfDay()))
                            ->pluck('request_id');
                        $images = MaintenanceRequestImage::whereIn('request_id', $requests)->get(['image_id', 'filename']);
                        $files['repairs'] = $images->pluck('filename')->all();
                        MaintenanceRequestImage::whereIn('image_id', $images->pluck('image_id'))->delete();

                        $referenced = DB::table('payments')->where('tenancy_id', $t->tenant_id)->exists()
                            || DB::table('bills')->where('tenancy_id', $t->tenant_id)->exists()
                            || DB::table('transactions')->where('tenancy_id', $t->tenant_id)->exists();
                        if (! $referenced) {
                            $t->delete();

                            return true;
                        }
                        $t->forceFill([
                            'accepted_ip' => null, 'accepted_user_agent' => null, 'termination_reason' => null,
                            'records_anonymised_at' => now(),
                        ])->save();

                        return false;
                    });
                    $gone ? $deleted++ : $anon++;
                    foreach ($files['checklist'] as $name) {
                        ChecklistPhotos::delete($name);
                    }
                    foreach ($files['repairs'] as $name) {
                        MaintenancePhotos::delete($name);
                    }
                }
            }, 'tenant_id');

        return [$anon, $deleted];
    }
}
