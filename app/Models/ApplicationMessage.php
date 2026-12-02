<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One message in a conversation between a tenant and a room's landlord. Plain text only; read_at = when the
 * other person saw it. Access rules: App\Support\MessageThread.
 * Two kinds of thread share the table: about an application (application_id) or about a running contract
 * (tenancy_id). Exactly one of the two is set (checked here on every save, and by a check constraint on Postgres).
 */
class ApplicationMessage extends Model
{
    protected $table = 'application_messages';

    /** Longest message, in characters. */
    public const MAX = 1000;

    protected $fillable = ['application_id', 'tenancy_id', 'sender_id', 'body'];

    protected function casts(): array
    {
        return [
            'application_id' => 'integer',
            'tenancy_id' => 'integer',
            'sender_id' => 'integer',
            'read_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if (($m->application_id === null) === ($m->tenancy_id === null)) {
                throw new \InvalidArgumentException('A message belongs to exactly one application or one contract.');
            }
        });
    }

    /** The contract thread this message is in (null for application threads). */
    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class, 'tenancy_id', 'tenant_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(RoomApplication::class, 'application_id', 'application_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id', 'user_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(MessageReport::class, 'message_id');
    }

    /**
     * Plain text: line breaks kept, other control/format characters (e.g. right-to-left overrides) and outer
     * spaces removed. The zero-width joiner / non-joiner stay: emoji like 👨‍👩‍👧 and some scripts need them.
     */
    public static function clean(mixed $body): ?string
    {
        if (! is_string($body)) {
            return null;
        }

        $text = trim(preg_replace('/[^\P{C}\n\t\x{200C}\x{200D}]/u', '', str_replace(["\r\n", "\r"], "\n", $body)) ?? '');

        // Nothing but joiners and spaces counts as empty.
        return preg_match('/^[\s\x{200C}\x{200D}]*$/u', $text) ? '' : $text;
    }
}
