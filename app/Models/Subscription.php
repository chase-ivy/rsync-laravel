<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A landlord's / sublessor's plan. Prices and room limits come from the pricing section of the home page and the SRS
 * (Starter free, Professional 399/month, Enterprise 699/month; yearly = 12 months with 20% off).
 *
 * Rules: with an Active plan a person can add rooms up to the plan's limit; Cancelled can't add new rooms (the
 * rooms already listed stay). Someone with no row has not picked a plan yet and is not limited (older accounts).
 * No online payment service is connected yet: changing plan records the price and a receipt number, nothing is charged.
 */
class Subscription extends Model
{
    protected $table = 'subscriptions';

    protected $fillable = ['user_id', 'plan', 'billing', 'status', 'amount', 'reference', 'started_at', 'renews_at', 'cancelled_at'];

    public const ACTIVE = 'Active';

    public const CANCELLED = 'Cancelled';

    public const ANNUAL_DISCOUNT = 0.20;

    /** key => name, price per month, room limit (null = unlimited), what it includes. Order = low to high. */
    public const PLANS = [
        'starter' => ['name' => 'Starter', 'monthly' => 0, 'rooms' => 1, 'blurb' => 'A lean option for first-time landlords.',
            'features' => ['1 room listing', 'Basic tenant management']],
        'professional' => ['name' => 'Professional', 'monthly' => 399, 'rooms' => 10, 'blurb' => 'For growing boarding houses.',
            'features' => ['Up to 10 room listings', 'Advanced tenant management', 'Transaction records & reports', 'Priority email & chat support', '3 featured listings a month']],
        'enterprise' => ['name' => 'Enterprise', 'monthly' => 699, 'rooms' => null, 'blurb' => 'For large operators.',
            'features' => ['Unlimited room listings', 'Full tenant management suite', 'Advanced analytics & reports', '24/7 phone & priority support', 'All listings always featured', 'Custom branding on listings']],
    ];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'amount' => 'float', 'started_at' => 'datetime', 'renews_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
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

    public static function forUser(User $user): ?self
    {
        return self::where('user_id', $user->user_id)->first();
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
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
            return [false, 'Your subscription is cancelled, so you cannot add new rooms. Subscribe to a plan on the Subscription page to add rooms again.'];
        }
        $limit = $sub->roomLimit();
        if ($limit !== null && Room::where('owner_id', $user->user_id)->count() >= $limit) {
            $name = self::PLANS[$sub->plan]['name'];

            return [false, "Your {$name} plan allows {$limit} " . ($limit === 1 ? 'room' : 'rooms') . '. Upgrade your plan on the Subscription page to add more.'];
        }

        return [true, null];
    }
}
