<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A landlord-entered water/electricity/other charge attached to one rental contract. */
class TenantBill extends Model
{
    protected $table = 'tenant_bills';

    protected $primaryKey = 'bill_id';

    protected $fillable = ['tenancy_id', 'bill_type', 'amount', 'due_date', 'description', 'status', 'paid_at'];

    protected function casts(): array
    {
        return ['tenancy_id' => 'integer', 'amount' => 'decimal:2', 'due_date' => 'date:Y-m-d', 'paid_at' => 'datetime'];
    }

    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class, 'tenancy_id', 'tenant_id');
    }
}
