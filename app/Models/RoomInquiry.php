<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row of `room_inquiries`: a question to a room's landlord, from a visitor or a logged-in user. */
class RoomInquiry extends Model
{
    protected $table = 'room_inquiries';

    public $timestamps = false;   // only created_at exists; the database fills it

    protected $fillable = ['room_id', 'user_id', 'name', 'contact', 'message'];

    public const MESSAGE_MIN = 10;

    public const MESSAGE_MAX = 1000;

    protected function casts(): array
    {
        return ['room_id' => 'integer', 'user_id' => 'integer', 'created_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }
}
