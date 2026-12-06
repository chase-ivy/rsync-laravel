<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Ending a contract early (ported from repair-reports/contracts, 20237789; request step added in the merge).
 * Sent to the tenant or the landlord: a request from the other side, its confirmation, its withdrawal, or the end.
 * A notice under the bell and an email; both open the contract (url). Sent through App\Support\Terminations,
 * which never lets a failed email undo the change.
 */
class TerminationNotice extends Notification
{
    public const REQUESTED = 'termination_requested';

    public const CONFIRMED = 'termination_confirmed';

    public const WITHDRAWN = 'termination_withdrawn';

    public const ENDED = 'termination_ended';

    public function __construct(
        public readonly string $kind,
        public readonly int $tenancyId,
        public readonly string $roomName,
        public readonly string $fromName,       // who did it (for ENDED: the other party)
        public readonly string $lastDay,        // "Jan 31, 2027"
        public readonly ?string $autoDay = null, // REQUESTED: the day it ends without a confirmation
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return match ($this->kind) {
            self::REQUESTED => "Request to end the contract for {$this->roomName}",
            self::CONFIRMED => "Early end confirmed for {$this->roomName}",
            self::WITHDRAWN => "Request to end the contract was withdrawn",
            default => "Your contract for {$this->roomName} has ended",
        };
    }

    public function sentence(): string
    {
        return match ($this->kind) {
            self::REQUESTED => "{$this->fromName} asked to end the contract for {$this->roomName} on {$this->lastDay}. Please confirm it, or it ends on {$this->autoDay} after the notice period.",
            self::CONFIRMED => "{$this->fromName} confirmed. The contract for {$this->roomName} ends on {$this->lastDay}.",
            self::WITHDRAWN => "{$this->fromName} withdrew the request to end the contract for {$this->roomName}. The contract continues.",
            default => "The contract for {$this->roomName} ended on {$this->lastDay}. Messages stay readable; bills after that day were removed.",
        };
    }

    public function url(): string
    {
        return route('contracts.show', $this->tenancyId) . '#ending';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $plain = fn (string $text) => ApplicationNotice::plain($text);

        return (new MailMessage)
            ->subject($this->title())
            ->greeting('Hello ' . $plain((string) $notifiable->name) . ',')
            ->line($plain($this->sentence()))
            ->action('Open the contract', $this->url())
            ->salutation('— RSYNC Team');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'tenancy_id' => $this->tenancyId,
            'room_name' => $this->roomName,
            'title' => $this->title(),
            'message' => $this->sentence(),
            'url' => $this->url(),
        ];
    }
}
