<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Request account deletion" on the Account page (Data Privacy Act, right to erasure). The person asks; an admin
 * carries it out on Admin > Deletion requests (App\Support\AccountEraser) or refuses it with a reason.
 * Status: Pending (waiting for an admin), Done (anonymised), Cancelled (the person took it back), Refused.
 */
class AccountDeletionRequest extends Model
{
    public $timestamps = false;

    public const PENDING = 'Pending';

    public const DONE = 'Done';

    public const CANCELLED = 'Cancelled';

    public const REFUSED = 'Refused';

    protected $fillable = ['user_id', 'reason', 'status', 'requested_at', 'decided_at', 'decided_by', 'decision_note'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by', 'user_id');
    }

    /** The open request of this person, if any. */
    public static function pendingFor(User $user): ?self
    {
        return self::where('user_id', $user->user_id)->where('status', self::PENDING)->latest('id')->first();
    }
}
