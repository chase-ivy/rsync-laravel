<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A landlord's / sublessor's plan. Prices and room limits come from the pricing section of the home page and the SRS
 * (Starter free, Professional 399/month, Enterprise 699/month; yearly = 12 months with 20% off).
 * Ported from the final-updates branch (R3im0n); effective dates added.
 *
 * When each change takes effect (no prorating):
 * - Subscribe and Upgrade: today. A new paid period starts today (renews_at = today + 1 month or 1 year).
 * - Downgrade: at the end of the paid period (pending_plan waits until renews_at). From the free plan there is nothing to wait for.
 * - Cancel: a paid plan keeps working until the end of the paid period (ends_at); the free plan ends today.
 * - The plan picked at sign-up starts with a 14-day free trial (trial_ends_at); nothing is charged.
 * Room limits are checked on the server when a room is added (canAddRoom). Someone with no row has not picked a
 * plan yet and is not limited (older accounts). No online payment service is connected yet: a change records the
 * price and a receipt number, nothing is charged.
 */
class Subscription extends Model
{
    protected $table = 'subscriptions';

    protected $fillable = ['user_id', 'plan', 'billing', 'status', 'amount', 'reference', 'started_at', 'renews_at', 'cancelled_at', 'ends_at', 'pending_plan', 'trial_ends_at'];

    public const ACTIVE = 'Active';

    public const CANCELLED = 'Cancelled';

    public const ANNUAL_DISCOUNT = 0.20;

    public const TRIAL_DAYS = 14;

    /** key => name, price per month, room limit (null = unlimited), what it includes. Order = low to high. */
    public const PLANS = [
        'starter' => ['name' => 'Starter', 'monthly' => 0, 'rooms' => 1, 'blurb' => 'A lean option for first-time landlords.',
            'features' => ['1 room listing', 'Basic tenant management']],
        'professional' => ['name' => 'Professional', 'monthly' => 399, 'rooms' => 10, 'blurb' => 'For growing boarding houses.',
            'features' => ['Up to 10 room listings', 'Advanced tenant management', 'Transaction records and reports', 'Priority email and chat support', '3 featured listings a month']],
        'enterprise' => ['name' => 'Enterprise', 'monthly' => 699, 'rooms' => null, 'blurb' => 'For large operators.',
            'features' => ['Unlimited room listings', 'Full tenant management suite', 'Advanced analytics and reports', 'Phone and priority support', 'All listings always featured', 'Custom branding on listings']],
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'amount' => 'float',
            'started_at' => 'datetime', 'renews_at' => 'datetime', 'cancelled_at' => 'datetime',
            'ends_at' => 'datetime', 'trial_ends_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /** "Starter", "Professional" ... from the sign-up form's plan name, or null. */
    public static function keyFromName(?string $name): ?string
    {
        foreach (self::PLANS as $key => $p) {
            if (strcasecmp($p['name'], (string) $name) === 0) {
                return $key;
            }
        }

        return null;
    }

    /** Price of one billing period: the monthly price, or 12 months less 20% for yearly. */
    public static function price(string $plan, string $billing): float
    {
        $monthly = (float) (self::PLANS[$plan]['monthly'] ?? 0);

        return $billing === 'annual' ? round($monthly * 12 * (1 - self::ANNUAL_DISCOUNT), 2) : $monthly;
    }

    /** 0 for Starter, 1 for Professional, 2 for Enterprise (higher = bigger plan). */
    public static function rank(string $plan): int
    {
        return (int) array_search($plan, array_keys(self::PLANS), true);
    }

    /** The person's plan, with a downgrade that has come due applied first. */
    public static function forUser(User $user): ?self
    {
        $sub = self::where('user_id', $user->user_id)->first();
        $sub?->applyDueChanges();

        return $sub;
    }

    /** The plan saved at sign-up: Active, monthly, with the free trial. Does nothing when the person already has a row. */
    public static function startFromSignUp(User $user, string $planKey): void
    {
        if (! isset(self::PLANS[$planKey]) || self::where('user_id', $user->user_id)->exists()) {
            return;
        }
        $paid = self::PLANS[$planKey]['monthly'] > 0;
        self::create([
            'user_id' => $user->user_id,
            'plan' => $planKey,
            'billing' => 'monthly',
            'status' => self::ACTIVE,
            'amount' => self::price($planKey, 'monthly'),
            'started_at' => now(),
            'trial_ends_at' => $paid ? now()->addDays(self::TRIAL_DAYS) : null,
            'renews_at' => $paid ? now()->addDays(self::TRIAL_DAYS) : null,
        ]);
    }

    /** A downgrade waits for the end of the paid period; once that day has come, it becomes the plan. */
    public function applyDueChanges(?CarbonInterface $now = null): void
    {
        $now ??= now();
        if ($this->pending_plan && isset(self::PLANS[$this->pending_plan]) && $this->renews_at && $this->renews_at->lte($now)) {
            $plan = $this->pending_plan;
            $paid = self::PLANS[$plan]['monthly'] > 0;
            $this->forceFill([
                'plan' => $plan,
                'amount' => self::price($plan, $this->billing),
                'started_at' => $this->renews_at,
                'renews_at' => $paid ? ($this->billing === 'annual' ? $this->renews_at->copy()->addYear() : $this->renews_at->copy()->addMonth()) : null,
                'pending_plan' => null,
                'trial_ends_at' => null,
            ])->save();
        }
    }

    /** True while the plan's rooms and features can be used: Active, or Cancelled but still inside the paid period. */
    public function isActive(): bool
    {
        return $this->status === self::ACTIVE || ($this->status === self::CANCELLED && $this->ends_at && $this->ends_at->isFuture());
    }

    /** Cancel was pressed (it may still be running until ends_at). */
    public function isCancelled(): bool
    {
        return $this->status === self::CANCELLED;
    }

    public function onTrial(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isFuture();
    }

    public function name(): string
    {
        return self::PLANS[$this->plan]['name'] ?? ucfirst((string) $this->plan);
    }

    /** Rooms this plan allows (null = unlimited). */
    public function roomLimit(): ?int
    {
        return self::PLANS[$this->plan]['rooms'] ?? null;
    }

    /**
     * May this person add one more room? [true, null] or [false, "why"].
     *
     * @return array{0: bool, 1: ?string}
     */
    public static function canAddRoom(User $user): array
    {
        $sub = self::forUser($user);
        if (! $sub) {
            return [true, null];
        }
        if (! $sub->isActive()) {
            return [false, 'Your subscription has ended, so you cannot add new rooms. Choose a plan on the Subscription page to add rooms again.'];
        }
        $limit = $sub->roomLimit();
        if ($limit !== null && Room::where('owner_id', $user->user_id)->count() >= $limit) {
            return [false, "Your {$sub->name()} plan allows {$limit} " . ($limit === 1 ? 'room' : 'rooms') . '. Upgrade your plan on the Subscription page to add more.'];
        }
        // A downgrade is waiting: the rooms must still fit the smaller plan when it starts (the same rule as Downgrade).
        $next = $sub->pending_plan ? (self::PLANS[$sub->pending_plan] ?? null) : null;
        if ($next && $next['rooms'] !== null && Room::where('owner_id', $user->user_id)->count() >= $next['rooms']) {
            return [false, "Your plan changes to {$next['name']} on " . $sub->renews_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y') . ", which allows {$next['rooms']} " . ($next['rooms'] === 1 ? 'room' : 'rooms') . ". To add more rooms, choose Keep {$sub->name()} on the Subscription page."];
        }

        return [true, null];
    }
}
