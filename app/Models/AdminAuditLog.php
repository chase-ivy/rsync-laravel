<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an admin did (approve, reject, suspend, restore, hide, dismiss, delete an account ...): Admin > Activity log.
 * Every admin form (POST under /admin) writes exactly one line: the controller's own line, or a plain one from
 * App\Http\Middleware\AuditAdminWrites. Lines are never deleted; the only edit is replacing a deleted person's email. Ported from feature/lease-admin-update (Zhoul09).
 */
class AdminAuditLog extends Model
{
    public $timestamps = false;

    /** Set when this request already wrote a line (App\Http\Middleware\AuditAdminWrites then adds none). */
    public static bool $recordedThisRequest = false;

    protected $fillable = ['admin_user_id', 'action', 'subject_type', 'subject_id', 'summary', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id', 'user_id');
    }

    /** Writes one line. Never throws: a failed log line must not undo what the admin did. */
    public static function record(?User $admin, string $action, ?string $subjectType, int|string|null $subjectId, string $summary): void
    {
        self::$recordedThisRequest = true;
        try {
            self::create([
            'admin_user_id' => $admin?->user_id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'summary' => mb_substr($summary, 0, 500),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
