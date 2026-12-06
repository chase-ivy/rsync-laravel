<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One row of `maintenance_requests`. Note: tenant_id points to users.user_id. */
class MaintenanceRequest extends Model
{
    protected $table = 'maintenance_requests';

    protected $primaryKey = 'request_id';

    public $timestamps = false;

    protected $fillable = [
        'tenant_id',
        'room_id',
        'description',
        'severity',
        'status',
        'resolved_at',
    ];

    /**
     * How serious the problem is, chosen by the tenant (ported from the repair-reports/contracts branch, 20237789).
     * key (saved) => [label, hint]. The landlord's lists show the most serious first.
     */
    public const SEVERITIES = [
        'Emergency' => ['Emergency', 'Danger to people or the building now: fire, flooding, sparks, gas smell.'],
        'High' => ['High', 'The room is hard to use: no water, no power, broken lock.'],
        'Medium' => ['Medium', 'Needs fixing soon, but you can still use the room.'],
        'Low' => ['Low', 'Small or cosmetic: a loose handle, a stain.'],
    ];

    public const DEFAULT_SEVERITY = 'Medium';

    /** ORDER BY for "most serious first" (unknown or empty counts as Medium). */
    public const SEVERITY_ORDER = "CASE severity WHEN 'Emergency' THEN 1 WHEN 'High' THEN 2 WHEN 'Low' THEN 4 ELSE 3 END";

    /** The severity word to show (older requests have none: Medium). */
    public function severityWord(): string
    {
        return isset(self::SEVERITIES[$this->severity]) ? $this->severity : self::DEFAULT_SEVERITY;
    }

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'room_id' => 'integer',
            'submitted_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** The user who submitted the request. */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id', 'user_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }

    /** Photos the tenant attached (oldest first). Private files: see MaintenancePhotos. */
    public function images(): HasMany
    {
        return $this->hasMany(MaintenanceRequestImage::class, 'request_id', 'request_id')->orderBy('image_id');
    }
}
