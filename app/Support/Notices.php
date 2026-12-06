<?php

namespace App\Support;

use App\Notifications\ApplicationNotice;
use App\Notifications\BillNotice;
use App\Notifications\ContractNotice;
use App\Notifications\InquiryNotice;
use App\Notifications\RepairNotice;
use App\Notifications\TenancyNotice;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

/**
 * The bell in the top bar (partials/notice-bell): how one notice looks in the list.
 * Every value is plain text; the page script puts it in with textContent.
 */
class Notices
{
    /** Notices per load ("Show older notices" loads this many more). */
    public const PAGE = 10;

    public static function present(DatabaseNotification $n): array
    {
        $data = (array) $n->data;

        return [
            'id' => (string) $n->id,
            'icon' => self::icon((string) $n->type, (string) ($data['kind'] ?? '')),
            'title' => (string) ($data['title'] ?? 'Notice'),
            'text' => (string) ($data['message'] ?? ''),
            'time' => self::when($n->created_at),
            'at' => $n->created_at?->toIso8601String(),
            'unread' => $n->read_at === null,
            'url' => route('notices.open', $n->id),
        ];
    }

    /** A Boxicons icon per kind of notice. */
    public static function icon(string $type, string $kind): string
    {
        return match (true) {
            $type === RepairNotice::class => 'bx-wrench',
            $type === BillNotice::class => 'bx-receipt',
            $type === InquiryNotice::class => 'bx-help-circle',
            $type === \App\Notifications\TerminationNotice::class => 'bx-calendar-x',
            $type === TenancyNotice::class => 'bx-message-rounded-dots',
            $type === ContractNotice::class => 'bx-file',
            $kind === ApplicationNotice::MESSAGE => 'bx-message-rounded-dots',
            $kind === ApplicationNotice::APPLIED => 'bx-user-plus',
            $kind === ApplicationNotice::CANCELLED, $kind === ApplicationNotice::REJECTED => 'bx-x-circle',
            $kind === ApplicationNotice::VERIFIED => 'bx-user-check',
            $kind === ApplicationNotice::VIEWING_CONFIRMED => 'bx-calendar-check',
            $kind === ApplicationNotice::VIEWING_PROPOSED => 'bx-calendar',
            default => 'bx-bell',
        };
    }

    /** "Just now", "12 minutes ago", "Today at 8:10 AM", "Yesterday at 8:10 AM", "Nov 28 at 3:42 PM", "Nov 28, 2025". */
    public static function when(?Carbon $at): string
    {
        if (! $at) {
            return '';
        }
        $now = now();
        $at = $at->copy()->setTimezone($now->getTimezone());
        $minutes = (int) floor($at->diffInMinutes($now, false));
        if ($minutes >= 0 && $minutes < 1) {
            return 'Just now';
        }
        if ($minutes >= 1 && $minutes < 60) {
            return $minutes === 1 ? '1 minute ago' : "{$minutes} minutes ago";
        }
        if ($at->isSameDay($now)) {
            return 'Today at ' . $at->format('g:i A');
        }
        if ($at->isSameDay($now->copy()->subDay())) {
            return 'Yesterday at ' . $at->format('g:i A');
        }

        return $at->year === $now->year ? $at->format('M j \a\t g:i A') : $at->format('M j, Y');
    }

    /** Where a notice may send the browser: only addresses on this site (else the person's home page). */
    public static function safeUrl(?string $url, string $fallback): string
    {
        $url = (string) $url;
        if (str_contains($url, '\\') || preg_match('/[\x00-\x20]/', $url)) {   // "/\evil.example" (browsers read it as //evil.example), spaces, control characters
            return $fallback;
        }
        $root = rtrim(url('/'), '/');
        if ($url !== '' && ($url === $root || str_starts_with($url, $root . '/') || (str_starts_with($url, '/') && ! str_starts_with($url, '//')))) {
            return $url;
        }

        return $fallback;
    }
}
