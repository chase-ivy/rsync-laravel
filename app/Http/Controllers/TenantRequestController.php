<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Tenancy;
use App\Support\MaintenancePhotos;
use App\Support\TenantRooms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * New tenant features (not in the old app): ask for maintenance and report a payment.
 * Both start as "Pending"; the room's landlord sees them and moves them along (payments: Confirm).
 * Only tenants who are currently renting a room can use them.
 */
class TenantRequestController extends Controller
{
    /** Repair photos: at most this many per request, each at most this many kB (the browser shrinks them first). */
    public const MAX_PHOTOS = 5;

    public const PHOTO_KB = 5120;

    /** Stored photo types and their file extension. */
    private const PHOTO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** POST /tenant/maintenance */
    public function storeMaintenance(Request $request): RedirectResponse
    {
        // Phase B: the form sends the contract (tenancy_id) the repair is for; older forms send room_id. With one
        // running contract nothing needs choosing. The server checks it is this tenant's own Active contract.
        $roomId = $this->repairRoom($request);
        if ($roomId === false) {
            return $this->back('err:Please choose which room this is for.', 'tenant.repairs')->withInput();
        }
        if ($roomId === null) {
            return $this->back('err:You can only ask for repairs for a room you are renting.', 'tenant.repairs')->withInput();
        }
        $request->merge(['room_id' => $roomId]);

        $v = Validator::make($request->all(), [
            'room_id' => ['required', 'integer'],
            'description' => ['required', 'string', 'max:1000'],
            // How serious (older forms without it: Medium).
            'severity' => ['nullable', 'string', 'in:' . implode(',', array_keys(MaintenanceRequest::SEVERITIES))],
            'photos' => ['nullable', 'array', 'max:' . self::MAX_PHOTOS],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . self::PHOTO_KB],
        ], [
            'description.required' => 'Please describe the problem.',
            'severity.in' => 'Please choose how serious the problem is from the list.',
            'photos.array' => 'Please choose the pictures again.',
            'photos.max' => 'You can add up to ' . self::MAX_PHOTOS . ' pictures.',
            'photos.*.uploaded' => 'A picture could not be uploaded. Please try a smaller picture.',
            'photos.*.file' => 'A picture could not be uploaded. Please try again.',
            'photos.*.image' => 'Pictures must be JPG, PNG or WEBP photos.',
            'photos.*.mimes' => 'Pictures must be JPG, PNG or WEBP photos.',
            'photos.*.max' => 'Each picture must be 5 MB or smaller.',
        ]);
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first(), 'tenant.repairs')->withInput();
        }

        // The room must be one the tenant is renting right now.
        if (! $this->rentsRoom($request, (int) $request->input('room_id'))) {
            return $this->back('err:You can only ask for repairs for a room you are renting.', 'tenant.repairs')->withInput();
        }

        // Photos first: if one can't be stored, nothing is saved and the tenant can try again.
        $photos = [];
        try {
            foreach ((array) $request->file('photos', []) as $file) {
                $mime = (string) $file->getMimeType();   // from the file's content, not its name
                if (! isset(self::PHOTO_TYPES[$mime])) {
                    throw new \InvalidArgumentException('Unexpected repair photo type.');
                }
                $name = Str::uuid()->toString() . '.' . self::PHOTO_TYPES[$mime];
                MaintenancePhotos::store($file, $name);
                $photos[] = ['filename' => $name, 'mime_type' => $mime, 'file_size' => (int) $file->getSize()];
            }
        } catch (\Throwable $e) {
            report($e);
            $this->forgetPhotos($photos);

            return $this->back("err:We couldn't save your pictures right now. Please try again, or send the request without pictures.", 'tenant.repairs')->withInput();
        }

        try {
            $req = DB::transaction(function () use ($request, $photos) {
                // submitted_at in the app's time zone: the column default (the database's CURRENT_TIMESTAMP) is UTC,
                // which showed new requests 8 hours early ("Sent today, 2:09 AM") and put them out of order.
                $req = (new MaintenanceRequest())->forceFill([
                    'tenant_id' => $request->user()->user_id,
                    'room_id' => (int) $request->input('room_id'),
                    'description' => trim($request->input('description')),
                    'severity' => $request->input('severity') ?: MaintenanceRequest::DEFAULT_SEVERITY,
                    'status' => 'Pending',
                    'submitted_at' => now(),
                ]);
                $req->save();
                foreach ($photos as $photo) {
                    $req->images()->create($photo + ['created_at' => now()]);
                }

                return $req;
            });
        } catch (\Throwable $e) {
            $this->forgetPhotos($photos);
            throw $e;
        }
        \App\Support\RepairNotifier::created($req, $request->user());   // never throws

        $n = count($photos);

        $stay = Tenancy::with('room.owner:user_id,name')->where('user_id', $request->user()->user_id)->where('status', 'Active')->where('room_id', $req->room_id)->first();

        return $this->back('Repair request sent' . ($n ? ' with ' . $n . ' ' . ($n === 1 ? 'picture' : 'pictures') : '') . '. ' . ucfirst(TenantRooms::landlordFirst($stay)) . ' was told.', 'tenant.repairs', $stay);
    }

    /** POST /tenant/payments */
    public function storePayment(Request $request): RedirectResponse
    {
        // The running contract the payment belongs to (so the landlord of that room sees it, nobody else).
        // Phase B: the form sends tenancy_id; it must be one of this tenant's own Active contracts. With exactly one
        // running contract an older form without it still works.
        $user = $request->user();
        $running = Tenancy::with('room.owner:user_id,name')->where('user_id', $user->user_id)->where('status', 'Active')->get();
        if ($running->isEmpty()) {
            return $this->back('err:You can only submit payments while you are renting a room.', 'tenant.payments');
        }
        if ($request->filled('tenancy_id')) {
            $tenancy = TenantRooms::own($user, $request->input('tenancy_id'));
            if (! $tenancy) {
                return $this->back('err:Please choose one of the rooms you rent.', 'tenant.payments')->withInput();
            }
        } elseif ($running->count() === 1) {
            $tenancy = $running->first();
        } else {
            return $this->back('err:Please choose which room this payment is for.', 'tenant.payments')->withInput();
        }

        $v = Validator::make($request->all(), [
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:today'],
        ], [
            'date.before_or_equal' => 'The payment date cannot be in the future.',
        ]);
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first(), 'tenant.payments', $tenancy)->withInput();
        }

        Payment::create([
            'user_id' => $request->user()->user_id,
            'tenancy_id' => $tenancy->tenant_id,
            'amount' => round((float) $request->input('amount'), 2),
            'date' => $request->input('date'),
            'status' => 'Pending',
        ]);

        // Only the room's landlord confirms it (Money page). RSYNC admins never see or confirm tenants' payments.
        $who = TenantRooms::landlordFirst($tenancy);

        return $this->back('Payment recorded. ' . ucfirst($who) . ' checks it, and then it shows as Confirmed.', 'tenant.payments', $tenancy);
    }

    /** Removes photos that were stored for a request that was not saved. */
    private function forgetPhotos(array $photos): void
    {
        foreach ($photos as $photo) {
            MaintenancePhotos::delete($photo['filename']);
        }
    }

    /**
     * The room a repair is for: from tenancy_id (one of this tenant's own Active contracts), else room_id as sent,
     * else the only running contract's room. False when the tenant rents 2 or more rooms and did not choose, or chose
     * a contract that is not theirs.
     */
    private function repairRoom(Request $request): int|string|false|null
    {
        if ($request->filled('tenancy_id')) {
            $t = TenantRooms::own($request->user(), $request->input('tenancy_id'));

            return $t ? (int) $t->room_id : false;
        }
        if ($request->filled('room_id')) {
            return $request->input('room_id');
        }
        $running = Tenancy::where('user_id', $request->user()->user_id)->where('status', 'Active')->pluck('room_id');

        return $running->count() === 1 ? (int) $running->first() : ($running->isEmpty() ? null : false);
    }

    private function rentsRoom(Request $request, int $roomId): bool
    {
        return Tenancy::where('user_id', $request->user()->user_id)
            ->where('room_id', $roomId)
            ->where('status', 'Active')
            ->exists();
    }

    /** Back to the page the form is on (Payments or Repairs), for that room when there are several, with a message. */
    private function back(string $msg, string $route, ?Tenancy $stay = null): RedirectResponse
    {
        $several = $stay && Tenancy::where('user_id', $stay->user_id)->where('status', 'Active')->count() > 1;

        return redirect()->route($route, $several ? ['room' => $stay->tenant_id] : [])->with('msg', $msg);
    }
}