<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone reported a message they received to the admin (one report per person per message). */
class MessageReport extends Model
{
    protected $table = 'message_reports';

    public const UPDATED_AT = null;

    public const REASON_MAX = 200;

    protected $fillable = ['message_id', 'reporter_id', 'reason'];

    protected function casts(): array
    {
        return [
            'message_id' => 'integer',
            'reporter_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ApplicationMessage::class, 'message_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id', 'user_id');
    }
}
