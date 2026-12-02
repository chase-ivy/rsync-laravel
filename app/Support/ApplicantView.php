<?php

namespace App\Support;

use App\Models\RoomApplication;

/**
 * What a landlord sees about one application to one of THEIR rooms (the caller checks the room is theirs).
 * Used by the Applicants window of a room (JSON) and the Applicants page (Blade), so both follow the same rules:
 *
 * - Always: name, initials, age, applied date, status.
 * - Only while the application is Waiting (Pending) or Verified: phone, email, Facebook, the valid ID link,
 *   the tenant's answers (move-in, stay, people, best way, note) and the viewing request.
 * - Rejected / Cancelled: none of that, plus a sentence saying why it is hidden.
 * - Messages ("Message" button, unread badge): only counted while open (MessageThread has the rules).
 * Never: birthday (only the age), emergency contact, the ID file itself (only the protected link).
 */
class ApplicantView
{
    /** $unread = unread messages from this applicant (MessageThread::unreadCounts). */
    public static function make(RoomApplication $a, int $unread = 0): array
    {
        $u = $a->user;
        $active = $a->isActive();

        $row = [
            'application_id' => (int) $a->application_id,
            'user_id' => (int) $a->user_id,
            'room_id' => (int) $a->room_id,
            'status' => $a->status,
            'status_word' => RoomApplication::statusWord($a->status),
            'applied_at' => $a->applied_at?->format('Y-m-d H:i:s'),
            'applied_words' => $a->applied_at?->format('M j, Y'),
            'name' => $u?->name ?? 'Former user',
            'initials' => $u?->initials() ?? '?',
            'age' => $u?->ageYears(),
            'active' => $active,
            'hidden_reason' => match ($a->status) {
                'Rejected' => 'Contact details are hidden because you rejected this application.',
                'Cancelled' => 'Contact details are hidden because they cancelled this application.',
                default => null,
            },
            'contact' => null,
            'details' => null,
            'viewing' => null,
            // Messages: open while the application is; a closed thread hides its messages from the landlord.
            'chat' => ['open' => $active, 'unread' => $active ? max(0, $unread) : 0],
        ];

        if (! $active || ! $u) {
            return $row;
        }

        $phone = (string) ($u->contact_number ?? '');
        $dial = preg_replace('/[^0-9+]/', '', $phone);
        $fb = (string) ($u->social_media_url ?? '');
        $row['contact'] = [
            'phone' => $phone !== '' ? $phone : null,
            'tel' => $dial !== '' ? 'tel:' . $dial : null,
            'sms' => $dial !== '' ? 'sms:' . $dial : null,
            'email' => $u->email,
            'mailto' => $u->email ? 'mailto:' . $u->email : null,
            // Only real web links (the Account page checks this too; older rows might not).
            'facebook' => preg_match('~^https?://~i', $fb) ? $fb : null,
            'valid_id_url' => $u->valid_id ? route('account.valid-id.show', $u->user_id) : null,
            'pref' => $a->contact_pref && isset(RoomApplication::CONTACT_PREFS[$a->contact_pref]) ? $a->contact_pref : null,
            'pref_word' => $a->contactPrefWord(),
        ];

        $row['details'] = [
            'move_in' => $a->move_in_date?->format('Y-m-d'),
            'move_in_words' => $a->move_in_date?->format('M j, Y'),
            'stay_words' => $a->stayWords(),
            'people_words' => $a->peopleWords(),
            'note' => $a->note !== null && trim($a->note) !== '' ? $a->note : null,
        ];

        if ($a->hasViewing()) {
            $firstName = strtok((string) $u->name, ' ') ?: $u->name;
            $row['viewing'] = [
                'words' => $a->viewingWords(),
                'date' => $a->viewing_at->format('Y-m-d'),
                'time' => $a->viewing_at->format('H:i'),
                'status' => $a->viewing_status,
                'by' => $a->viewing_proposed_by,
                'by_words' => $a->viewing_proposed_by === 'landlord' ? 'You suggested this time' : "Asked by {$firstName}",
                'confirmed' => $a->viewing_status === RoomApplication::VIEWING_CONFIRMED,
                'past' => $a->viewingIsPast(),
                'needs_answer' => $a->viewingWaitsFor('landlord'),   // Confirm is offered
            ];
        }

        return $row;
    }
}
