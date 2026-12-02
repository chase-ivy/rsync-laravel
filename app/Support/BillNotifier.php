<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\BillNotice;

/**
 * How a BillNotice reaches a person. Neither way can ever throw: a failure is written to the log.
 */
class BillNotifier
{
    /**
     * From a web request (a landlord adds a bill, a tenant says they paid): the dashboard notice right away,
     * the email after the response so a slow mail server never makes the page wait. (Same as the repair notices.)
     */
    public static function fromRequest(User $to, BillNotice $notice): void
    {
        ApplicationNotifier::send($to, $notice);
    }

    /**
     * From the daily run (`bills:remind`): both now, each on its own. Returns true when the dashboard
     * notice was saved: the run only counts a reminder as sent then, so a database hiccup is retried the next day,
     * while a failed email (Brevo down) is only logged, never repeated as a second dashboard notice.
     */
    public static function now(User $to, BillNotice $notice): bool
    {
        $saved = false;
        try {
            $to->notifyNow($notice, ['database']);
            $saved = true;
        } catch (\Throwable $e) {
            report($e);
        }
        try {
            $to->notifyNow($notice, ['mail']);
        } catch (\Throwable $e) {
            report($e);
        }

        return $saved;
    }
}
