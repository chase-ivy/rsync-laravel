<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** One row of `payments`. */
class Payment extends Model
{
    protected $table = 'payments';

    protected $primaryKey = 'payment_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'tenancy_id',   // the contract it belongs to (ported from feature/lease-admin-update)
        'amount',
        'date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'tenancy_id' => 'integer',
            'amount' => 'decimal:2',
            'date' => 'date:Y-m-d',
        ];
    }

    /** The contract this record belongs to (null for older records that could not be matched). */
    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class, 'tenancy_id', 'tenant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
