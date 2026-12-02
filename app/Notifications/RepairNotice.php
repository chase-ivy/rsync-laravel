<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * News about a repair (maintenance) request:
 * - NEW: a tenant sent a request, to the room's landlord;
 * - UPDATED: the landlord (or the admin) moved it along or replied, to the tenant.
 * The dashboard notice shows the start of the problem the tenant wrote (they wrote it to this landlord);
 * the email never contains it, nor the landlord's reply. Sent through App\Support\RepairNotifier.
 */
class RepairNotice extends Notification
{
    public const NEW = 'repair_new';

    public const UPDATED = 'repair_updated';

    /**
     * @param  string  $change  for UPDATED: 'In Progress', 'Completed' or 'reply'
     */
    public function __construct(
        public readonly string $kind,
        public readonly int $requestId,
        public readonly string $roomName,
        public readonly string $fromName,
        public readonly string $problem = '',
        public readonly string $change = '',
        public readonly bool $forMail = false,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return $this->kind === self::NEW
            ? "New repair request for {$this->roomName}"
            : 'Your repair request was updated';
    }

    public function sentence(): string
    {
        $problem = $this->forMail || $this->problem === '' ? '' : Str::limit(preg_replace('/\s+/', ' ', $this->problem), 120);
        if ($this->kind === self::NEW) {
            return $problem !== '' ? "{$this->fromName}: {$problem}" : "{$this->fromName} sent a repair request for {$this->roomName}. Log in to RSYNC to read it.";
        }
        $about = $problem !== '' ? " \"{$problem}\"" : " for {$this->roomName}";

        return match ($this->change) {
            'In Progress' => "{$this->fromName} started work on your request{$about}.",
            'Completed' => "{$this->fromName} marked your request{$about} as done.",
            default => "{$this->fromName} replied to your request{$about}.",
        };
    }

    public function url(): string
    {
        return $this->kind === self::NEW
            ? route('landlord.maintenance') . '#repair-' . $this->requestId
            : route('tenant.dashboard') . '#maintenance';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $plain = fn (string $t) => ApplicationNotice::plain($t);
        $mail = new self($this->kind, $this->requestId, $plain($this->roomName), $plain($this->fromName), '', $this->change, true);

        return (new MailMessage)
            ->subject($mail->title())
            ->greeting('Hello ' . $plain((string) $notifiable->name) . ',')
            ->line($mail->sentence())
            ->action($this->kind === self::NEW ? 'Open repairs' : 'Open my repairs', $this->url())
            ->salutation('— RSYNC Team');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'request_id' => $this->requestId,
            'room_name' => $this->roomName,
            'title' => $this->title(),
            'message' => $this->sentence(),
            'url' => $this->url(),
        ];
    }
}
