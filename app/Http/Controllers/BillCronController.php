<?php

namespace App\Http\Controllers;

use App\Support\BillReminders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * POST /cron/bills — runs the daily bill job for an outside scheduler (Render's free plan has no cron).
 * Needs "Authorization: Bearer <BILLS_CRON_TOKEN>". Without a token in the settings the address does not exist (404),
 * and a wrong token gets the same 404, so nobody can tell it is there. Safe to call often: nothing is sent twice.
 */
class BillCronController extends Controller
{
    public function run(Request $request): JsonResponse
    {
        $token = (string) config('bills.cron_token');
        abort_if(strlen($token) < 20 || ! hash_equals($token, (string) $request->bearerToken()), 404);

        $stats = BillReminders::run();
        Cache::put(BillReminders::LAST_RUN_KEY, now('Asia/Manila')->toDateString(), now()->addDays(2));

        return response()->json(['status' => 'success'] + $stats);
    }
}
