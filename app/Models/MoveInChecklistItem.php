<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One item of a move-in checklist: its condition (good / damaged / missing), a note and up to 3 photos. */
class MoveInChecklistItem extends Model
{
    protected $table = 'move_in_checklist_items';

    protected $fillable = ['checklist_id', 'area', 'item_key', 'label', 'condition', 'note', 'updated_by'];

    protected function casts(): array
    {
        return ['checklist_id' => 'integer'];
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(MoveInChecklist::class, 'checklist_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(MoveInChecklistPhoto::class, 'item_id')->orderBy('id');
    }

    public function conditionWord(): string
    {
        return MoveInChecklist::CONDITIONS[$this->condition] ?? 'Not checked yet';
    }
}
