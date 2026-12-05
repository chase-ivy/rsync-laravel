<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row of `reports`. */
class Report extends Model
{
    protected $table = 'reports';

    protected $primaryKey = 'report_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'room_id',
        'subject',
        'message',
        'status',
        'type',
    ];

    public const LISTING = 'listing';

    public const LANDLORD = 'landlord';

    /** Reasons to pick from (key => words). The words are saved as the report's subject. */
    public const LISTING_REASONS = [
        'fake' => 'Fake or misleading listing',
        'price' => 'Wrong price or hidden fees',
        'rented' => 'Room is already rented',
        'unsafe' => 'Unsafe or not as described',
        'other' => 'Something else',
    ];

    public const LANDLORD_REASONS = [
        'unfair' => 'Unfair conditions or charges',
        'scam' => 'Scam or asked for money outside the system',
        'harass' => 'Rude, threatening or harassing',
        'deposit' => 'Not returning a deposit',
        'other' => 'Something else',
    ];

    /** Pending, Reviewed and Resolved are the database's values. A report is "open" until an admin resolves it. */
    public const OPEN = ['Pending', 'Reviewed'];

    public static function reasons(string $type): array
    {
        return $type === self::LANDLORD ? self::LANDLORD_REASONS : self::LISTING_REASONS;
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'room_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }
}