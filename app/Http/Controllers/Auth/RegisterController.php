<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PasswordRules;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Replaces registration.php.
 */
class RegisterController extends Controller
{
    /** Plans from the pricing section of the home page (index.php). */
    public const PLANS = ['Starter', 'Professional', 'Enterprise'];

    /**
     * GET /register
     * - From "Sign up" (no ?plan): two big choices (role); a plan choice appears for landlord/sublessor.
     *   ?role=landlord (e.g. from How it works) picks "I rent out rooms" already.
     * - From a pricing button (?plan=Professional): role is locked to landlord, plan already chosen.
     */
    public function show(Request $request)
    {
        $plan = $this->validPlan($request->query('plan'));

        return view('auth.register', [
            'error' => null,
            'lockedPlan' => $plan,
            'selectedPlan' => $plan,
            'selectedRole' => $plan !== '' ? 'landlord' : $this->validRole($request->query('role')),
        ]);
    }

    /** POST /register — same flow as registration.php. */
    public function store(Request $request)
    {
        $role = (string) $request->input('role', '');
        $plan = $this->validPlan($request->input('plan'));
        $lockedPlan = $request->boolean('plan_locked') ? $plan : '';

        $page = fn (string $error, string $field = '') => view('auth.register', [
            'error' => $error,
            'errorField' => $field,   // that field gets a red border
            'lockedPlan' => $lockedPlan,
            'selectedPlan' => $plan,
            'selectedRole' => $role !== '' ? $role : ($lockedPlan !== '' ? 'landlord' : ''),
        ]);

        // Server-side checks (security fix S6: the old page only checked in the browser).
        // Only email, password and role are asked here; name and birthday are added later on the Account page.
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:100'],
            'password' => PasswordRules::rules(),
            'role' => ['required', 'in:tenant,landlord,sublessor'],
            // Landlords and sublessors must pick a plan; tenants don't have one.
            'plan' => ['required_if:role,landlord,sublessor', 'nullable', 'in:' . implode(',', self::PLANS)],
            // Data Privacy Act: a box the person ticks themselves (never ticked for them).
            'agree' => ['accepted'],
        ], [
            'agree.accepted' => 'Please tick the box to agree to the Terms and conditions and the Privacy notice.',
            'email.required' => 'Please enter your email.',
            'email.email' => 'Please enter a valid email address.',
            'role.required' => 'Please choose: looking for a room, or renting out rooms.',
            'plan.required_if' => 'Please choose a plan.',
        ] + PasswordRules::messages());
        if ($validator->fails()) {
            return $page($validator->errors()->first(), (string) array_key_first($validator->errors()->messages()));
        }

        $email = (string) $request->input('email');

        // The email already has an account: say the same thing as for a new account, so this form cannot be used
        // to find out who uses RSYNC (security review M3). The owner of the email gets a short note instead.
        $existing = User::whereRaw('LOWER(email) = LOWER(?)', [$email])->first();
        if ($existing) {
            $this->tellOwner($existing);

            return $this->done();
        }

        try {
            $user = User::create([
                'email' => $email,
                'password' => Hash::make((string) $request->input('password')),
                'role' => $role,
            ]);
            // What they agreed to, and when (Terms and conditions + Privacy notice, config/privacy.php).
            $user->forceFill(['consented_at' => now(), 'consent_version' => (string) config('privacy.notice_version')])->save();
        } catch (QueryException $e) {
            report($e);
            return $page('Something went wrong. Please try again.');
        }

        // Landlords and sublessors: the plan they picked is saved (Subscription, with the free trial).
        if (in_array($role, ['landlord', 'sublessor'], true)) {
            try {
                \App\Models\Subscription::startFromSignUp($user, (string) \App\Models\Subscription::keyFromName($plan));
            } catch (\Throwable $e) {
                report($e);   // the account exists; the plan can still be chosen on the Subscription page
            }
        }

        // Laravel sends the email-verification link when this event fires (Part C3).
        event(new Registered($user));

        return $this->done();
    }

    /** The same answer for a new account and for an email that already has one. */
    private function done()
    {
        return redirect()->to(route('login') . '?registered=1')
            ->with('status', 'Thank you. We sent an email to that address. Open it to verify your email, then log in.');
    }

    /** Someone tried to sign up with an email that has an account: tell its owner (at most once every 10 minutes). */
    private function tellOwner(User $user): void
    {
        if (! \Illuminate\Support\Facades\Cache::add('signup-exists:' . $user->user_id, true, now()->addMinutes(10))) {
            return;
        }
        $email = $user->email;
        $login = route('login');
        $reset = route('password.request');
        \Illuminate\Support\defer(fn () => rescue(fn () => \Illuminate\Support\Facades\Mail::raw(
            "Hello,\n\nSomeone tried to create a new RSYNC account with this email address. You already have an account.\n\n"
            . "Log in: {$login}\nForgot your password? {$reset}\n\nIf this was not you, you can ignore this email. Nothing was changed.\n\nRSYNC",
            fn ($m) => $m->to($email)->subject('RSYNC: you already have an account')
        )));
    }

    /** Returns the role if someone can sign up as it, otherwise ''. */
    private function validRole(mixed $role): string
    {
        return in_array($role, ['tenant', 'landlord', 'sublessor'], true) ? $role : '';
    }

    /** Returns the plan name if it is one of PLANS, otherwise ''. */
    private function validPlan(mixed $plan): string
    {
        return in_array($plan, self::PLANS, true) ? $plan : '';
    }
}
