<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One photo of a move-in checklist item. The file is private (App\Support\ChecklistPhotos) and only opens through
 * GET /checklist-photos/{photo}, for the contract's tenant and the room's landlord (everyone else: 404).
 */
class MoveInChecklistPhoto extends Model
{
    protected $table = 'move_in_checklist_photos';

    public $timestamps = false;

    protected $fillable = ['item_id', 'filename', 'mime_type', 'file_size', 'uploaded_by', 'created_at'];

    protected function casts(): array
    {
        return ['item_id' => 'integer', 'file_size' => 'integer', 'uploaded_by' => 'integer', 'created_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(MoveInChecklistItem::class, 'item_id');
    }

    public function url(): string
    {
        return route('checklists.photos.show', $this->id);
    }
}
