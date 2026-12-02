<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * News about a room application, for the landlord or the tenant: a dashboard notice and an email.
 * Only names, the room name (and address for a confirmed viewing) and the viewing time are included:
 * never phone numbers, notes or ID details.
 * Sent through App\Support\ApplicationNotifier, which keeps a failed email from breaking the request.
 */
class ApplicationNotice extends Notification
{
    public const APPLIED = 'applied';                       // to the landlord

    public const CANCELLED = 'cancelled';                   // to the landlord

    public const VERIFIED = 'verified';                     // to the tenant

    public const REJECTED = 'rejected';                     // to the tenant

    public const VIEWING_PROPOSED = 'viewing_proposed';     // to the other side

    public const VIEWING_CONFIRMED = 'viewing_confirmed';   // to the other side

    public const MESSAGE = 'message';                       // a new chat message, to the other side (never the text itself)

    /**
     * @param  string  $for  who gets it: 'landlord' or 'tenant' (decides the link)
     * @param  string  $fromName  the person who did it (the tenant for a landlord, the landlord for a tenant)
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $for,
        public readonly int $applicationId,
        public readonly string $roomName,
        public readonly string $fromName,
        public readonly ?string $viewing = null,      // "Sat, Nov 28 · 10:00 AM"
        public readonly ?string $address = null,
        public readonly array $extra = [],            // saved with the dashboard notice (e.g. when the last email went out)
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function title(): string
    {
        return match ($this->kind) {
            self::APPLIED => "New application for {$this->roomName}",
            self::CANCELLED => "Application cancelled for {$this->roomName}",
            self::VERIFIED => "Your application for {$this->roomName} was verified",
            self::REJECTED => "Your application for {$this->roomName} was not accepted",
            self::VIEWING_PROPOSED => "New viewing time for {$this->roomName}",
            self::VIEWING_CONFIRMED => "Viewing confirmed for {$this->roomName}",
            self::MESSAGE => "New message from {$this->fromName} about {$this->roomName}",
            default => 'Application update',
        };
    }

    /** One or two plain sentences for the email and the dashboard. */
    public function sentence(): string
    {
        $when = $this->viewing;

        return match ($this->kind) {
            self::APPLIED => "{$this->fromName} applied for {$this->roomName}."
                . ($when ? " They would like to see the room on {$when}. Please confirm or pick another time." : ''),
            self::CANCELLED => "{$this->fromName} cancelled their application for {$this->roomName}.",
            self::VERIFIED => "{$this->fromName} verified your application for {$this->roomName}. They will contact you about the next steps.",
            self::REJECTED => "{$this->fromName} rejected your application for {$this->roomName}. You can apply for other rooms.",
            // The landlord suggests a time to the tenant; the tenant asks the landlord for one.
            self::VIEWING_PROPOSED => $this->for === 'tenant'
                ? "{$this->fromName} suggested {$when} for you to see {$this->roomName}. Please accept this time or pick another one."
                : "{$this->fromName} asked to see {$this->roomName} on {$when}. Please confirm this time or pick another one.",
            self::VIEWING_CONFIRMED => "{$this->fromName} confirmed the viewing of {$this->roomName} on {$when}."
                . ($this->address ? " Place: {$this->address}." : ''),
            // Privacy: the message itself is never in a notice or an email.
            self::MESSAGE => "You have a new message from {$this->fromName} about {$this->roomName}. Log in to RSYNC to read it.",
            default => '',
        };
    }

    /** Where the notice leads: the landlord's Applicants page, or the tenant's Applications section. */
    public function url(): string
    {
        if ($this->kind === self::MESSAGE) {   // opens the conversation
            return $this->for === 'landlord'
                ? route('landlord.applicants') . '?chat=' . $this->applicationId . '#app-' . $this->applicationId
                : route('tenant.dashboard') . '?chat=' . $this->applicationId . '#applications';
        }

        return $this->for === 'landlord'
            ? route('landlord.applicants') . '#app-' . $this->applicationId
            : route('tenant.dashboard') . '#applications';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting('Hello ' . self::plain((string) $notifiable->name) . ',')
            // Names, room and address are typed by users: as plain text, so "[Pay here](https://…)" in a
            // name can't become a link in the email (the email body is Markdown).
            ->line((new self($this->kind, $this->for, $this->applicationId, self::plain($this->roomName), self::plain($this->fromName),
                $this->viewing, $this->address === null ? null : self::plain($this->address)))->sentence())
            ->action($this->kind === self::MESSAGE ? 'Read the message' : ($this->for === 'landlord' ? 'Open my applicants' : 'Open my applications'), $this->url())
            ->salutation('— RSYNC Team');
    }

    /** Text with Markdown's link / emphasis / heading characters escaped (HTML is escaped by the mail view). */
    public static function plain(string $text): string
    {
        return preg_replace('/([\\\\`*_\[\]()#!|~])/', '\\\\$1', $text) ?? $text;
    }

    /** Saved in notifications.data (JSON) for the dashboards. */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'application_id' => $this->applicationId,
            'room_name' => $this->roomName,
            'title' => $this->title(),
            'message' => $this->sentence(),
            'url' => $this->url(),
        ] + $this->extra;
    }
}
