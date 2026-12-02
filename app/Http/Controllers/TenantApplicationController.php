<?php

namespace App\Http\Controllers;

use App\Models\RoomApplication;
use App\Notifications\ApplicationNotice;
use App\Support\ApplicationNotifier;
use App\Support\ViewingTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The tenant's own applications (Applications section of the tenant dashboard):
 * cancel one, accept the viewing time the landlord suggested, or ask for another time.
 * Plain form posts that come back to the dashboard with a one-line message.
 */
class TenantApplicationController extends Controller
{
    /** POST /tenant/applications/{id}/cancel */
    public function cancel(Request $request, int $id): RedirectResponse
    {
        $app = $this->mine($request, $id);
        if (! $app->isActive()) {
            return $this->back('err:This application is already closed.');
        }

        $app->forceFill(['status' => 'Cancelled'])->save();
        ApplicationNotifier::toLandlord($app, ApplicationNotice::CANCELLED);

        return $this->back('Your application for ' . ($app->room?->room_name ?? 'the room') . ' was cancelled. The landlord can no longer see your contact details for it.');
    }

    /** POST /tenant/applications/{id}/viewing/accept — the time the landlord suggested is fine. */
    public function acceptViewing(Request $request, int $id): RedirectResponse
    {
        $app = $this->mine($request, $id);
        if (! $app->isActive()) {
            return $this->back('err:This application is closed.');
        }
        if (! $app->viewingWaitsFor('tenant')) {
            return $this->back('err:There is no new viewing time from the landlord to accept.');
        }

        $app->confirmViewing();
        ApplicationNotifier::toLandlord($app, ApplicationNotice::VIEWING_CONFIRMED);

        return $this->back('Viewing confirmed: ' . $app->viewingWords() . '. The landlord was told.');
    }

    /** POST /tenant/applications/{id}/viewing/propose — ask for a (different) day and time. */
    public function proposeViewing(Request $request, int $id): RedirectResponse
    {
        $app = $this->mine($request, $id);
        if (! $app->isActive()) {
            return $this->back('err:This application is closed.');
        }

        [$at, $message] = ViewingTime::parse($request->input('viewing_date'), $request->input('viewing_time'), required: true);
        if (! $at) {
            return $this->back('err:' . $message, $id);
        }
        if ($app->hasViewing() && $app->viewing_at->equalTo($at) && $app->viewing_proposed_by === 'tenant') {
            return $this->back('err:You already asked for this time.', $id);
        }

        $app->proposeViewing($at, 'tenant');
        ApplicationNotifier::toLandlord($app, ApplicationNotice::VIEWING_PROPOSED);

        return $this->back('You asked to see the room on ' . $app->viewingWords() . '. The landlord will confirm or pick another time.');
    }

    /** The tenant's own application, or 404 (someone else's looks the same as a missing one). */
    private function mine(Request $request, int $id): RoomApplication
    {
        return RoomApplication::with('room:room_id,room_name,owner_id,address')
            ->whereKey($id)
            ->where('user_id', $request->user()->user_id)
            ->firstOrFail();
    }

    /** Back to the Applications section with a message ("err:..." = red). $reopen: open the time window again. */
    private function back(string $msg, ?int $reopen = null): RedirectResponse
    {
        $redirect = redirect()->to(route('tenant.dashboard') . '#applications')->with('msg', $msg);

        return $reopen ? $redirect->with('viewing_reopen', $reopen) : $redirect;
    }
}
