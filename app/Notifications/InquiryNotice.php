<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * A question about a room from someone who may not have an account (the "Ask the landlord" form on the room page),
 * for the room's landlord: a dashboard notice and an email. The person wrote the name, the way to reach them and the
 * message for this landlord, so the landlord needs them to answer. Sent through App\Support\ApplicationNotifier.
 */
class InquiryNotice extends Notification
{
    public const KIND = 'inquiry';

    public function __construct(
        public readonly int $roomId,
        public readonly string $roomName,
        public readonly string $fromName,
        public readonly string $contact,
        public readonly string $message,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return "New question about {$this->roomName}";
    }

    /** One short line for the bell: who asked and the start of the question. */
    public function sentence(): string
    {
        return "{$this->fromName} asked about {$this->roomName}: " . Str::limit(preg_replace('/\s+/', ' ', $this->message), 100);
    }

    public function url(): string
    {
        return route('landlord.applicants') . '#inquiries';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $plain = fn (string $text) => ApplicationNotice::plain($text);   // typed by a visitor: no Markdown links in the email

        return (new MailMessage)
            ->subject($this->title())
            ->greeting('Hello ' . $plain((string) $notifiable->name) . ',')
            ->line($plain($this->fromName) . ' asked about ' . $plain($this->roomName) . ' on RSYNC.')
            ->line('Their message: ' . $plain(Str::limit($this->message, 600)))
            ->line('Reach them at: ' . $plain($this->contact))
            ->action('Open my applicants', $this->url())
            ->salutation('— RSYNC Team');
    }

    /** Saved in notifications.data (JSON) for the dashboards. */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => self::KIND,
            'room_id' => $this->roomId,
            'room_name' => $this->roomName,
            'title' => $this->title(),
            'message' => $this->sentence(),
            'url' => $this->url(),
        ];
    }
}
