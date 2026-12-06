<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PasswordReset;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Forgot password with a 6-digit code (OTP).
 *
 * Step 1 (email)        — same as forgot_password.php.
 * Step 2 (code)         — verify_otp.php was linked from the old app but never existed; built new.
 * Step 3 (new password) — built new; ends with the "Password updated" message login.php already shows.
 */
class ForgotPasswordController extends Controller
{
    /** Wrong codes allowed before the code stops working. */
    private const MAX_ATTEMPTS = 5;

    // ---------- Step 1: email ----------

    /** GET /forgot-password */
    public function showEmailForm()
    {
        return view('auth.forgot-password', ['error' => null]);
    }

    /** Codes one email may be sent per hour (stops email bombing; the route also limits each IP). */
    private const SENDS_PER_HOUR = 5;

    /**
     * POST /forgot-password. The answer is the same whether or not the email has an account (security review M3):
     * the code form opens either way, and only a real account gets an email. The code is stored hashed (M2).
     */
    public function sendCode(Request $request)
    {
        $email = mb_substr(trim((string) $request->input('email', '')), 0, 100);
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return view('auth.forgot-password', ['error' => 'Please enter a valid email address.']);
        }

        $request->session()->put('reset_email', $email);
        $request->session()->forget(['reset_verified', 'dev_otp']);

        // Case-insensitive like the old MariaDB database.
        $user = User::whereRaw('LOWER(email) = LOWER(?)', [$email])->first();
        $sendKey = 'otp-send:' . sha1(mb_strtolower($email));
        if (! $user || $user->anonymised_at || RateLimiter::tooManyAttempts($sendKey, self::SENDS_PER_HOUR)) {
            return redirect()->route('password.otp');
        }
        RateLimiter::hit($sendKey, 3600);
        $request->session()->put('reset_email', $user->email);

        // Delete old codes for this email, then make a new one that expires in 10 minutes.
        PasswordReset::whereRaw('LOWER(email) = LOWER(?)', [$user->email])->delete();

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        PasswordReset::create([
            'email' => $user->email,
            'otp' => '',                     // the code itself is never stored, only its hash
            'code_hash' => Hash::make($otp),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'used' => false,
        ]);

        try {
            Mail::raw(
                "Hello {$user->name},\n\n"
                . "Your RSYNC password reset code is: {$otp}\n\n"
                . "This code expires in 10 minutes.\n"
                . "If you did not ask for it, ignore this email. Your password stays the same.\n\n"
                . 'RSYNC',
                fn ($message) => $message->to($user->email)->subject('RSYNC: your password reset code')
            );
            $sent = true;
        } catch (Throwable $e) {
            report($e);   // written to storage/logs/laravel.log
            $sent = false;
        }

        // Old app's "DEV FALLBACK": on your own PC, show the code on screen when emails
        // only go to the log file, or when sending failed.
        if (app()->isLocal() && (! $sent || config('mail.default') === 'log')) {
            $request->session()->put('dev_otp', $otp);
        } elseif (! $sent) {
            PasswordReset::where('email', $user->email)->delete();
            $request->session()->forget('reset_email');

            return view('auth.forgot-password', ['error' => "We couldn't send the email right now. Please try again later."]);
        }

        return redirect()->route('password.otp');
    }

    // ---------- Step 2: code ----------

    /** GET /verify-otp */
    public function showCodeForm(Request $request)
    {
        if (! $request->session()->has('reset_email')) {
            return redirect()->route('password.request');
        }

        return view('auth.verify-otp', [
            'email' => $request->session()->get('reset_email'),
            'devOtp' => $request->session()->get('dev_otp'),
            'error' => null,
        ]);
    }

    /**
     * POST /verify-otp. Wrong tries are counted on the code's row in the database with one atomic UPDATE, so many
     * requests sent at once cannot get more than MAX_ATTEMPTS guesses (the old counter lived in the session).
     */
    public function checkCode(Request $request)
    {
        $email = $request->session()->get('reset_email');
        if (! $email) {
            return redirect()->route('password.request');
        }

        $code = trim((string) $request->input('otp', ''));
        $reset = PasswordReset::whereRaw('LOWER(email) = LOWER(?)', [$email])->where('used', false)->latest('id')->first();

        // Take one try first. 0 rows changed = no tries left (or the code was used meanwhile).
        $tookTry = $reset && PasswordReset::whereKey($reset->id)->where('used', false)
            ->where('attempts', '<', self::MAX_ATTEMPTS)->increment('attempts') === 1;

        $valid = $tookTry
            && $reset->expires_at->isFuture()
            && preg_match('/^\d{6}$/', $code)
            && $reset->code_hash
            && Hash::check($code, $reset->code_hash);

        if (! $valid) {
            $left = $reset ? self::MAX_ATTEMPTS - (int) PasswordReset::whereKey($reset->id)->value('attempts') : 1;
            if ($reset && $left <= 0) {
                PasswordReset::whereKey($reset->id)->update(['used' => true]);   // the code stops working
            }

            return view('auth.verify-otp', [
                'email' => $email,
                'devOtp' => $request->session()->get('dev_otp'),
                'error' => $reset && $left <= 0
                    ? 'Too many wrong codes. Please ask for a new code.'
                    : 'That code is wrong or has expired.',
            ]);
        }

        $request->session()->put('reset_verified', $reset->email);
        $request->session()->forget(['reset_attempts', 'dev_otp']);

        return redirect()->route('password.reset');
    }

    // ---------- Step 3: new password ----------

    /** GET /reset-password */
    public function showResetForm(Request $request)
    {
        if (! $request->session()->has('reset_verified')) {
            return redirect()->route('password.request');
        }

        return view('auth.reset-password', ['error' => null]);
    }

    /** POST /reset-password */
    public function reset(Request $request)
    {
        $email = $request->session()->get('reset_verified');
        if (! $email) {
            return redirect()->route('password.request');
        }

        $password = (string) $request->input('password', '');
        if ($password === '') {
            return view('auth.reset-password', ['error' => 'Please enter a new password.']);
        }
        if ($password !== (string) $request->input('password_confirmation', '')) {
            return view('auth.reset-password', ['error' => 'Passwords do not match.']);
        }
        // Same strength rule as registration: 8+ characters, upper and lower case letters, a number.
        $strength = \Illuminate\Support\Facades\Validator::make($request->only('password', 'password_confirmation'), [
            'password' => \App\Support\PasswordRules::rules(),
        ], \App\Support\PasswordRules::messages());
        if ($strength->fails()) {
            return view('auth.reset-password', ['error' => $strength->errors()->first()]);
        }

        $user = User::where('email', $email)->first();
        $reset = PasswordReset::where('email', $email)->where('used', false)->latest('id')->first();

        // The code must still be valid (not used, not expired) at the moment of saving.
        if (! $user || ! $reset || ! $reset->expires_at->isFuture()) {
            $request->session()->forget(['reset_email', 'reset_verified']);

            return redirect()->route('password.request');
        }

        $user->password = Hash::make($password);
        $user->setRememberToken(\Illuminate\Support\Str::random(60));   // logs out "Keep me logged in" on other devices
        // Getting the code proves they own the email, so it counts as verified too.
        if (! $user->hasVerifiedEmail()) {
            $user->email_verified_at = now();
        }
        $user->save();

        $reset->update(['used' => true]);

        // Log out every other device: sessions saved in the database for this person are removed (review L9).
        if (config('session.driver') === 'database') {
            \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $user->user_id)->delete();
        }

        // Tell the owner by email. If sending fails, the new password still counts.
        try {
            $user->notify(new \App\Notifications\PasswordChanged(now()));
        } catch (Throwable $e) {
            report($e);
        }

        $request->session()->forget(['reset_email', 'reset_verified', 'reset_attempts', 'dev_otp']);
        $request->session()->put('reset_success', 'Password updated. Please sign in.');

        return redirect()->route('login');
    }
}
