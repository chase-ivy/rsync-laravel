<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The move-in checklist of one contract (Phase B, adviser item 5). Both sides fill it in on move-in day; the tenant
 * sends it (then it is locked), the landlord acknowledges it. It is the record used again at move-out.
 */
class MoveInChecklist extends Model
{
    protected $table = 'move_in_checklists';

    protected $fillable = ['tenancy_id', 'submitted_at', 'acknowledged_at', 'landlord_note'];

    /** Areas and their standard items, in the order they are shown. key => [area label, [item key => item label]]. */
    public const AREAS = [
        'room' => ['Room', [
            'walls' => 'Walls and ceiling',
            'floor' => 'Floor',
            'door' => 'Door and lock',
            'windows' => 'Windows and curtains',
            'lights' => 'Lights and outlets',
        ]],
        'bathroom' => ['Bathroom', [
            'toilet' => 'Toilet',
            'sink' => 'Sink and faucet',
            'shower' => 'Shower and drain',
        ]],
        'furniture' => ['Furniture', [
            'bed' => 'Bed and mattress',
            'table' => 'Table and chair',
            'cabinet' => 'Cabinet or closet',
        ]],
        'appliances' => ['Appliances', [
            'fan' => 'Electric fan',
            'other_appliances' => 'Other appliances in the room',
        ]],
        'keys' => ['Keys', [
            'room_key' => 'Room key',
            'gate_key' => 'Gate or main door key',
        ]],
    ];

    /** Condition key => words on screen. */
    public const CONDITIONS = ['good' => 'Good', 'damaged' => 'Has damage', 'missing' => 'Missing'];

    public const MAX_PHOTOS = 3;

    protected function casts(): array
    {
        return ['tenancy_id' => 'integer', 'submitted_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class, 'tenancy_id', 'tenant_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MoveInChecklistItem::class, 'checklist_id');
    }

    /** The checklist of a contract, made with the standard items the first time anyone opens it. */
    public static function for(Tenancy $tenancy): self
    {
        $list = self::firstOrCreate(['tenancy_id' => $tenancy->tenant_id]);
        $have = $list->items()->pluck('item_key')->all();
        foreach (self::AREAS as $area => [, $items]) {
            foreach ($items as $key => $label) {
                if (! in_array($key, $have, true)) {
                    $list->items()->create(['area' => $area, 'item_key' => $key, 'label' => $label]);
                }
            }
        }

        return $list;
    }

    public function isLocked(): bool
    {
        return $this->submitted_at !== null;
    }
}
