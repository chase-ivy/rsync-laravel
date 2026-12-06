<?php

namespace App\Notifications;

use App\Models\Bill;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Everything about bills, in two directions (the "for" value):
 *
 * To the tenant:  NEW (the landlord sent a bill), UPCOMING (due soon), DUE_TODAY, OVERDUE, PAID (the landlord confirmed).
 * To the landlord: REPORTED (a tenant says they paid; please confirm), DIGEST_UPCOMING and DIGEST_OVERDUE
 *                  (one notice for all the tenants' bills, so ten tenants don't mean ten emails).
 *
 * Two channels: an email and a row in `notifications` (the dashboard / bell). Sent through
 * App\Support\BillNotifier, which keeps a failed email from breaking a request or the daily run.
 * (Ported from the billsNotification branch by R3im0n; links point to the tenant's Payments page.)
 */
class BillNotice extends Notification
{
    public const NEW = 'bill_new';

    public const UPCOMING = 'bill_upcoming';

    public const DUE_TODAY = 'bill_due_today';

    public const OVERDUE = 'bill_overdue';

    public const PAID = 'bill_paid';

    public const REPORTED = 'bill_reported';

    public const DIGEST_UPCOMING = 'bill_digest_upcoming';

    public const DIGEST_OVERDUE = 'bill_digest_overdue';

    /**
     * @param  string  $for  'tenant' or 'landlord' (decides the link)
     * @param  string  $billTitle  "Rent", "Water", "November water" (for a digest: empty)
     * @param  string  $fromName  the other person (the landlord for a tenant, the tenant for a landlord)
     * @param  int  $daysLeft  to the due date (negative = late)
     * @param  int  $count  digests only: how many bills
     * @param  int  $windowDays  digests only: "within the next N days"
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $for,
        public readonly ?int $billId,
        public readonly string $billTitle,
        public readonly string $roomName,
        public readonly string $fromName,
        public readonly float $amount,
        public readonly ?string $dueDate,
        public readonly int $daysLeft = 0,
        public readonly int $count = 0,
        public readonly int $windowDays = 0,
    ) {
    }

    /** Builds the notice from a bill (names are copied, so the notice still reads well later). */
    public static function forBill(Bill $bill, string $kind, string $for, int $daysLeft = 0): self
    {
        $bill->loadMissing('tenancy.room.owner', 'tenancy.user');
        $tenancy = $bill->tenancy;
        $from = $for === 'tenant'
            ? (string) ($tenancy?->room?->owner?->name ?? 'Your landlord')
            : (string) ($tenancy?->user?->name ?? 'Your tenant');

        return new self($kind, $for, (int) $bill->bill_id, $bill->title(), (string) ($tenancy?->room?->room_name ?? 'the room'),
            $from, (float) $bill->amount, $bill->due_date?->toDateString(), $daysLeft);
    }

    /** One notice for a landlord about $count bills worth $total together. */
    public static function digest(string $kind, int $count, float $total, int $windowDays = 0): self
    {
        return new self($kind, 'landlord', null, '', '', '', $total, null, 0, $count, $windowDays);
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        $t = $this->billTitle;
        $s = $this->count === 1 ? '' : 's';

        return match ($this->kind) {
            self::NEW => "New bill from {$this->fromName}: {$t}",
            self::UPCOMING => "{$t} is due " . $this->inWords(),
            self::DUE_TODAY => "{$t} is due today",
            self::OVERDUE => "{$t} is late",
            self::PAID => "{$t} marked as paid",
            self::REPORTED => "{$this->fromName} says {$t} was paid",
            self::DIGEST_UPCOMING => "{$this->count} bill{$s} coming due",
            self::DIGEST_OVERDUE => "{$this->count} late bill{$s}",
            default => 'Bill notice',
        };
    }

    /** One plain sentence for the email and the dashboard. $forMail escapes Markdown in typed-in names (see ApplicationNotice::plain). */
    public function sentence(bool $forMail = false): string
    {
        $e = fn (string $text) => $forMail ? ApplicationNotice::plain($text) : $text;
        $t = $e($this->billTitle);
        $room = $e($this->roomName);
        $from = $e($this->fromName);
        $money = $this->money();
        $date = $this->dueDate ? Carbon::parse($this->dueDate)->format('D, M j, Y') : '';
        $s = $this->count === 1 ? '' : 's';
        $are = $this->count === 1 ? 'is' : 'are';

        return match ($this->kind) {
            self::NEW => "{$from} sent you a bill: {$t}, {$money} for {$room}, due {$date}.",
            self::UPCOMING => "Your {$t} bill of {$money} for {$room} is due on {$date} ({$this->inWords()}). Please pay it on time.",
            self::DUE_TODAY => "Your {$t} bill of {$money} for {$room} is due today. Please pay it today.",
            self::OVERDUE => "Your {$t} bill of {$money} for {$room} was due on {$date} ({$this->lateWords()}) and is not paid yet.",
            self::PAID => "{$from} confirmed your payment of the {$t} bill ({$money}) for {$room}. Thank you.",
            self::REPORTED => "{$from} says they paid the {$t} bill ({$money}) for {$room}. Please check and confirm it.",
            self::DIGEST_UPCOMING => "{$this->count} tenant bill{$s} totaling {$money} {$are} due within the next {$this->windowDays} days.",
            self::DIGEST_OVERDUE => "{$this->count} tenant bill{$s} totaling {$money} {$are} past the due date and still unpaid.",
            default => '',
        };
    }

    /** Where the notice leads: the tenant's Payments page, or the landlord's Bills page (at the bill, when it is one bill). */
    public function url(): string
    {
        $at = $this->billId ? '#bill-' . $this->billId : '';

        return $this->for === 'tenant'
            ? route('tenant.payments') . ($at ?: '#bills')
            : route('landlord.bills') . $at;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->forMailSubject())
            ->greeting('Hello ' . ApplicationNotice::plain((string) $notifiable->name) . ',')
            ->line($this->sentence(true))
            ->action($this->for === 'tenant' ? 'View my bills' : 'Open bills', $this->url())
            ->salutation('— RSYNC Team');
    }

    /** Saved in notifications.data (JSON) for the dashboards and the bell. */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'bill_id' => $this->billId,
            'room_name' => $this->roomName,
            'amount' => $this->amount,
            'due_date' => $this->dueDate,
            'title' => $this->title(),
            'message' => $this->sentence(),
            'url' => $this->url(),
        ];
    }

    private function forMailSubject(): string
    {
        // Subjects are plain text (not Markdown), so the typed-in words go in as they are.
        return $this->title();
    }

    private function money(): string
    {
        return '₱' . number_format($this->amount, 2);
    }

    /** "today" / "tomorrow" / "in 7 days". */
    private function inWords(): string
    {
        return match (true) {
            $this->daysLeft <= 0 => 'today',
            $this->daysLeft === 1 => 'tomorrow',
            default => "in {$this->daysLeft} days",
        };
    }

    /** "1 day late" / "3 days late". */
    private function lateWords(): string
    {
        $n = max(1, -$this->daysLeft);

        return $n === 1 ? '1 day late' : "{$n} days late";
    }
}
