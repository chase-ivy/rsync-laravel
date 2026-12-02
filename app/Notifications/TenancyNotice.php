<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * News about a running contract for the tenant or the room's landlord. For now one kind: a new message in
 * the conversation about the stay. Like ApplicationNotice::MESSAGE it never contains the message itself.
 * Sent through App\Support\ApplicationNotifier::message(), which keeps a failed email from breaking the request.
 */
class TenancyNotice extends Notification
{
    public const MESSAGE = 'message';

    /** @param  string  $for  who gets it: 'landlord' or 'tenant' (decides the link) */
    public function __construct(
        public readonly string $kind,
        public readonly string $for,
        public readonly int $tenancyId,
        public readonly string $roomName,
        public readonly string $fromName,
        public readonly array $extra = [],   // saved with the dashboard notice (e.g. when the last email went out)
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return "New message from {$this->fromName} about {$this->roomName}";
    }

    public function sentence(): string
    {
        return "You have a new message from {$this->fromName} about {$this->roomName}. Log in to RSYNC to read it.";
    }

    /** Opens the conversation: the landlord's Tenants page, or the tenant's My room. */
    public function url(): string
    {
        return $this->for === 'landlord'
            ? route('landlord.tenants') . '?chat=t' . $this->tenancyId . '#tenancy-' . $this->tenancyId
            : route('tenant.dashboard') . '?chat=t' . $this->tenancyId . '#overview';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $plain = fn (string $t) => ApplicationNotice::plain($t);

        return (new MailMessage)
            ->subject($this->title())
            ->greeting('Hello ' . $plain((string) $notifiable->name) . ',')
            ->line((new self($this->kind, $this->for, $this->tenancyId, $plain($this->roomName), $plain($this->fromName)))->sentence())
            ->action('Read the message', $this->url())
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
        ] + $this->extra;
    }
}
