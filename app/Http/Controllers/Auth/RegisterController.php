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
        if ($request->user()) {
            return redirect()->route($request->user()->homeRoute());
        }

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
        ], [
            'email.required' => 'Please enter your email.',
            'email.email' => 'Please enter a valid email address.',
            'role.required' => 'Please choose: looking for a room, or renting out rooms.',
            'plan.required_if' => 'Please choose a plan.',
        ] + PasswordRules::messages());
        if ($validator->fails()) {
            return $page($validator->errors()->first(), (string) array_key_first($validator->errors()->messages()));
        }

        $email = (string) $request->input('email');

        // Same message as legacy; case-insensitive like the old MariaDB database.
        if (User::whereRaw('LOWER(email) = LOWER(?)', [$email])->exists()) {
            return $page('Email already exists.', 'email');
        }

        try {
            $user = User::create([
                'email' => $email,
                'password' => Hash::make((string) $request->input('password')),
                'role' => $role,
            ]);
        } catch (QueryException $e) {
            report($e);
            return $page('Something went wrong. Please try again.');
        }

        // Laravel sends the email-verification link when this event fires (Part C3).
        event(new Registered($user));

        return redirect()->to(route('login') . '?registered=1')
            ->with('status', 'Account created! We sent a verification link to your email.');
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
