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

    /** Wrong tries from one IP address for ANY email in TRIES_WINDOW before that address must wait (password spraying). */
    public const MAX_IP_TRIES = 30;

    /** GET /login — the sign-in page. */
    public function show(Request $request)
    {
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
        // Too many wrong tries from this address across all emails (security review M4).
        $ipKey = 'login-ip:' . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, self::MAX_IP_TRIES)) {
            return $this->locked($request, $email, RateLimiter::availableIn($ipKey));
        }

        // Legacy MariaDB matched emails case-insensitively; keep that on PostgreSQL.
        $user = User::whereRaw('LOWER(email) = LOWER(?)', [$email])->first();

        // No such account: still check a password hash, so the answer takes as long as for a real account
        // and the timing does not tell who has an account (security review M3).
        $ok = $user ? Hash::check($password, $user->password) : (Hash::check($password, self::dummyHash()) && false);

        if (! $ok) {
            RateLimiter::hit($triesKey, self::TRIES_WINDOW);
            RateLimiter::hit($ipKey, self::TRIES_WINDOW);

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

        RateLimiter::clear($triesKey);
        RateLimiter::clear($lockKey);

        // Suspended by an admin (ported from feature/lease-admin-update): the right password still does not log in.
        if ($user->account_suspended_at) {
            return $this->page($request, null, [
                'email' => $email,
                'loginError' => 'This account is suspended. Contact RSYNC support if you think this is a mistake.',
            ]);
        }

        // "Keep me logged in": Laravel sets a long-lived cookie tied to users.remember_token.
        // Not for admins (security review M8): an admin session ends when the browser closes.
        Auth::login($user, $request->boolean('remember') && $user->role !== 'admin');

        // Security fix (S8): new session ID after login, prevents session fixation.
        $request->session()->regenerate();

        // Email verification (new feature): unverified users may log in and look around,
        // but get a fresh link (at most once every 10 minutes) and a reminder banner.
        // The email is sent after the response, so a slow mail server never delays the login.
        if (! $user->hasVerifiedEmail() && Cache::add('verify-link-sent:' . $user->user_id, true, now()->addMinutes(10))) {
            defer(fn () => rescue(fn () => $user->sendEmailVerificationNotification()));   // a mail error is logged
        }

        return redirect()->route($user->homeRoute());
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

    /** A fixed bcrypt hash to compare against when the email has no account (same work, same timing). */
    private static function dummyHash(): string
    {
        return Cache::rememberForever('login-dummy-hash', fn () => Hash::make(Str::random(32)));
    }

    /** GET /logout — old links and bookmarks: a small page with the Log out button (logging out needs a form). */
    public function confirmLogout(Request $request)
    {
        if (! $request->user()) {
            return redirect()->route('login');
        }

        return view('auth.logout');
    }

    /** POST /logout — same as logout.php: end the session, go to login. */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}