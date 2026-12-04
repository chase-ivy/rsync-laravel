<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['admin_user_id', 'action', 'subject_type', 'subject_id', 'summary', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id', 'user_id');
    }

    public static function record(?User $admin, string $action, ?string $subjectType, int|string|null $subjectId, string $summary): void
    {
        self::create([
            'admin_user_id' => $admin?->user_id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'summary' => mb_substr($summary, 0, 500),
            'created_at' => now(),
        ]);
    }
}
