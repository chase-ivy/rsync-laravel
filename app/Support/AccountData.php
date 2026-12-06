<?php

namespace App\Support;

use App\Models\ApplicationMessage;
use App\Models\Bill;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Review;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;

/**
 * "Download my data" (Data Privacy Act, right of access and data portability): one JSON file with the person's own
 * records. Lists are built field by field (never toArray()), so nothing about other people is added by accident:
 * the other side of a contract or chat is named, but their phone, email and ID are not included.
 */
class AccountData
{
    public static function for(User $user): array
    {
        $tenancyIds = Tenancy::where('user_id', $user->user_id)->pluck('tenant_id');
        $date = fn ($d) => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : ($d === null ? null : (string) $d);
        $time = fn ($d) => $d instanceof \DateTimeInterface ? $d->format(DATE_ATOM) : ($d === null ? null : (string) $d);

        $data = [
            'about' => 'Your data in RSYNC, made on ' . now('Asia/Manila')->toDayDateTimeString() . ' (Philippine time). See ' . route('privacy') . ' for what each part is for and how long it is kept.',
            'profile' => [
                'name' => $user->getRawOriginal('name'),
                'email' => $user->email,
                'role' => $user->role,
                'birthday' => $user->birthday?->toDateString(),
                'contact_number' => $user->contact_number,
                'social_media_url' => $user->social_media_url,
                'emergency_contact' => [
                    'name' => $user->emergency_contact_name,
                    'relationship' => $user->emergency_contact_relationship,
                    'number' => $user->emergency_contact_number,
                ],
                'email_verified_at' => $time($user->email_verified_at),
                'created_at' => $time($user->created_at),
                'terms_and_privacy_accepted_at' => $time($user->consented_at),
                'terms_and_privacy_version' => $user->consent_version,
                'has_profile_photo' => (bool) $user->profile_photo,
                'has_valid_id' => (bool) $user->valid_id,
                'documents_uploaded' => array_values(array_filter(array_keys(User::OWNER_DOCUMENTS), fn ($k) => (bool) $user->{$k})),
            ],
            'applications' => RoomApplication::with('room:room_id,room_name')->where('user_id', $user->user_id)->orderBy('application_id')->get()
                ->map(fn ($a) => [
                    'room' => $a->room?->room_name, 'status' => $a->status, 'applied_at' => $time($a->applied_at),
                    'move_in_date' => $date($a->move_in_date), 'stay_length' => $a->stay_length, 'people_count' => $a->people_count,
                    'contact_pref' => $a->contact_pref, 'note' => $a->note, 'viewing_at' => $time($a->viewing_at),
                ])->all(),
            'tenancies' => Tenancy::with('room:room_id,room_name,address')->where('user_id', $user->user_id)->orderBy('tenant_id')->get()
                ->map(fn ($t) => [
                    'contract' => Tenancy::code($t->tenant_id), 'room' => $t->room?->room_name, 'address' => $t->room?->address,
                    'start_date' => $date($t->start_date), 'end_date' => $date($t->end_date), 'status' => $t->status,
                    'monthly_rent' => $t->monthly_rent, 'deposit' => $t->deposit, 'advance_months' => $t->advance_months,
                    'accepted_at' => $time($t->accepted_at),
                ])->all(),
            'payments' => Payment::where('user_id', $user->user_id)->orderBy('date')->orderBy('payment_id')->get()
                ->map(fn ($p) => ['date' => $date($p->date), 'amount' => $p->amount, 'status' => $p->status, 'contract' => $p->tenancy_id ? Tenancy::code($p->tenancy_id) : null])->all(),
            'bills' => Bill::whereIn('tenancy_id', $tenancyIds)->orderBy('due_date')->orderBy('bill_id')->get()
                ->map(fn ($b) => ['contract' => Tenancy::code($b->tenancy_id), 'type' => $b->type, 'label' => $b->label, 'amount' => $b->amount,
                    'due_date' => $date($b->due_date), 'status' => $b->status, 'paid_at' => $time($b->paid_at)])->all(),
            'repairs' => MaintenanceRequest::with('room:room_id,room_name')->where('tenant_id', $user->user_id)->orderBy('request_id')->get()
                ->map(fn ($r) => ['room' => $r->room?->room_name, 'description' => $r->description, 'severity' => $r->severity ?? null,
                    'status' => $r->status, 'submitted_at' => $time($r->submitted_at), 'resolved_at' => $time($r->resolved_at),
                    'landlord_note' => $r->landlord_note])->all(),
            'messages_sent' => ApplicationMessage::where('sender_id', $user->user_id)->orderBy('id')->get()
                ->map(fn ($m) => ['sent_at' => $time($m->created_at), 'body' => $m->body,
                    'about' => $m->tenancy_id ? 'contract ' . Tenancy::code($m->tenancy_id) : 'application ' . $m->application_id])->all(),
            'reviews' => Review::where('user_id', $user->user_id)->orderBy('id')->get()
                ->map(fn ($r) => ['type' => $r->type, 'rating' => $r->rating, 'comment' => $r->comment, 'created_at' => $time($r->created_at),
                    'hidden' => $r->hidden_at !== null])->all(),
        ];

        // Landlords and sublessors: their own listings (what is public anyway) and how many contracts they hold.
        if ($user->isOwner()) {
            $data['rooms'] = $user->ownedRooms()->orderBy('room_id')->get(['room_id', 'room_name', 'address', 'price', 'status'])
                ->map(fn ($r) => ['room' => $r->room_name, 'address' => $r->address, 'price' => $r->price, 'status' => $r->status])->all();
            $data['contracts_as_landlord'] = Tenancy::whereHas('room', fn ($q) => $q->where('owner_id', $user->user_id))->count();
        }

        return $data;
    }
}
