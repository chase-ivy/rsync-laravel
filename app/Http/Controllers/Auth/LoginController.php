<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\RoomFilters;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/**
 * Replaces login.php, logout.php and oopPHP::login().
 */
class LoginController extends Controller
{
    /** Wrong tries allowed before the lock (RTM NFR-15). */
    public const MAX_TRIES = 5;

    /** How long the lock lasts, in seconds. */
    public const LOCK_SECONDS = 60;

    /** Wrong tries are counted for this long (seconds); a lock starts the count again. */
    public const TRIES_WINDOW = 15 * 60;

    /** GET /login — the sign-in page. */
    public function show(Request $request)
    {
        // Already logged in: no need to see the form again.
        if ($request->user()) {
            $request->session()->reflash();   // keep a message such as "You do not have access to that page."

            return redirect()->route($request->user()->homeRoute());
        }

        return $this->page($request, $request->session()->pull('reset_success') ?? $request->session()->get('status'));
    }

    /** POST /login — same checks and redirects as oopPHP::login(), plus the lock after 5 wrong tries. */
    public function login(Request $request)
    {
        $email = (string) $request->input('email', '');
        $password = (string) $request->input('password', '');
        [$triesKey, $lockKey] = $this->limiterKeys($request, $email);

        // Locked: do not even check the password until the minute is over.
        if (RateLimiter::tooManyAttempts($lockKey, 1)) {
            return $this->locked($request, $email, RateLimiter::availableIn($lockKey));
        }

        // Legacy MariaDB matched emails case-insensitively; keep that on PostgreSQL.
        $user = User::whereRaw('LOWER(email) = LOWER(?)', [$email])->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($triesKey, self::TRIES_WINDOW);

            if (RateLimiter::attempts($triesKey) >= self::MAX_TRIES) {
                // 5th wrong try: lock this email on this device for a full minute.
                RateLimiter::clear($triesKey);
                RateLimiter::hit($lockKey, self::LOCK_SECONDS);
                event(new Lockout($request));

                return $this->locked($request, $email, RateLimiter::availableIn($lockKey));
            }

            // Was alert('Invalid login credentials.'); now a message on the page (works without JavaScript).
            return $this->page($request, $request->session()->pull('reset_success'), [
                'email' => $email,
                'loginError' => "That email and password don't match. Try again or reset your password.",
            ]);
        }

        // A suspended account cannot log in (checked after the password, so the page does not reveal which emails exist).
        if ($user->account_suspended_at) {
            return $this->page($request, null, [
                'email' => $email,
                'loginError' => 'This account is suspended. Contact RSYNC support if you think this is a mistake.',
            ]);
        }

        RateLimiter::clear($triesKey);
        RateLimiter::clear($lockKey);

        // "Keep me logged in": Laravel sets a long-lived cookie tied to users.remember_token.
        Auth::login($user, $request->boolean('remember'));

        // Security fix (S8): new session ID after login, prevents session fixation.
        $request->session()->regenerate();

        // Email verification (new feature): unverified users may log in and look around,
        // but get a fresh link (at most once every 10 minutes) and a reminder banner.
        // The email is sent after the response, so a slow mail server never delays the login.
        if (! $user->hasVerifiedEmail() && Cache::add('verify-link-sent:' . $user->user_id, true, now()->addMinutes(10))) {
            defer(fn () => rescue(fn () => $user->sendEmailVerificationNotification()));   // a mail error is logged
        }

        // Visibility of system status: tell the person the login worked (the dashboards show the 'msg' flash).
        $first = Str::of((string) $user->name)->explode(' ')->first();

        return redirect()->route($user->homeRoute())
            ->with('msg', $first ? "Welcome back, {$first}." : 'You are logged in.');
    }

    /** The sign-in page. $extra: email (to keep it typed), loginError, lockSeconds. */
    private function page(Request $request, ?string $resetMsg, array $extra = [])
    {
        return view('auth.login', $extra + [
            'resetMsg' => $resetMsg,
            'email' => '',
            'loginError' => null,
            'lockSeconds' => null,
            'stats' => RoomFilters::stats(),
        ]);
    }

    private function locked(Request $request, string $email, int $seconds)
    {
        $seconds = max(1, $seconds);
        $wait = $seconds >= 60 ? '1 minute' : $seconds . ' ' . Str::plural('second', $seconds);

        return $this->page($request, null, [
            'email' => $email,
            'loginError' => "Too many tries. Please wait {$wait} and try again.",
            'lockSeconds' => $seconds,
        ]);
    }

    /** Wrong tries and the lock are kept per email (any capitals) and per IP address. */
    private function limiterKeys(Request $request, string $email): array
    {
        $key = Str::lower(trim($email)) . '|' . $request->ip();

        return ['login-tries:' . $key, 'login-lock:' . $key];
    }

    /**
     * GET /logout asks "Log out?" first (Cancel goes back to the person's own page).
     * A GET link can no longer end a session by itself: another website could trigger it.
     */
    public function confirmLogout(Request $request)
    {
        if (! $request->user()) {
            return redirect()->route('login');
        }

        return view('auth.logout', ['backRoute' => $request->user()->homeRoute()]);
    }

    /** POST /logout — end the session, go to login with a confirmation message. */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been logged out.');
    }
}