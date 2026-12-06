<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * RSYNC user — mapped to the existing `users` table.
 *
 * Differences from Laravel's default User model (all required by the RSYNC schema):
 * - primary key is `user_id` (not `id`)
 * - there is no `updated_at` column, so Laravel's automatic timestamps are off
 *   (`created_at` is filled by the database default)
 * - there is no `remember_token` column, so "remember me" is switched off
 *
 * MustVerifyEmail (new feature): new users get a link by email; until they click it,
 * email_verified_at is empty and routes with the 'verified' middleware are blocked.
 * (The old `verified` column is something else: the admin approving a user — see the Admin Dashboard.)
 */
class User extends Authenticatable implements MustVerifyEmail
{
    use Notifiable;

    protected $table = 'users';

    protected $primaryKey = 'user_id';

    public $timestamps = false;

    protected $fillable = [
        'name',
        'age',
        'email',
        'password',
        'role',
    ];

    // Never in JSON or arrays (defence in depth, security review L2): pages build their own arrays.
    protected $hidden = [
        'password', 'remember_token', 'valid_id', 'business_permit', 'fire_safety_certificate', 'sanitary_permit',
        'barangay_clearance', 'contact_number', 'birthday', 'emergency_contact_name', 'emergency_contact_relationship',
        'emergency_contact_number',
    ];

    protected function casts(): array
    {
        return [
            'age' => 'integer',
            'verified' => 'boolean',
            'consented_at' => 'datetime',            // Terms and Privacy notice accepted at sign-up (consent_version says which)
            'anonymised_at' => 'datetime',           // the account was deleted on request (AccountEraser)
            'approved_without_documents_at' => 'datetime',
            'account_suspended_at' => 'datetime',   // set by an admin (Accounts page); a suspended person cannot log in
            'verification_rejected_at' => 'datetime',
            'business_permit_uploaded_at' => 'datetime',
            'fire_safety_certificate_uploaded_at' => 'datetime',
            'sanitary_permit_uploaded_at' => 'datetime',
            'barangay_clearance_uploaded_at' => 'datetime',
            'birthday' => 'date:Y-m-d',
            'valid_id_uploaded_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Documents a landlord / sublessor uploads so the admin can check the boarding house is legal
     * (see docs/VERIFICATION_REQUIREMENTS.md). The key is also the users column with the private
     * file name; "{key}_uploaded_at" holds the upload time. business_permit is the original column.
     */
    public const OWNER_DOCUMENTS = [
        'business_permit' => [
            'label' => "Business permit (Mayor's Permit)",
            'issuer' => 'City Hall, Business Permits and Licensing Office (BPLO)',
            'required' => true,
        ],
        'fire_safety_certificate' => [
            'label' => 'Fire Safety Inspection Certificate (FSIC)',
            'issuer' => 'Bureau of Fire Protection (BFP)',
            'required' => true,
        ],
        'sanitary_permit' => [
            'label' => 'Sanitary Permit',
            'issuer' => 'City Health Services Office',
            'required' => true,
        ],
        'barangay_clearance' => [
            'label' => 'Barangay Business Clearance',
            'issuer' => 'Your barangay hall',
            'required' => false,
        ],
    ];

    /** Required documents this owner has not uploaded yet, as [key => label]. */
    public function missingRequiredDocuments(): array
    {
        $missing = [];
        foreach (self::OWNER_DOCUMENTS as $key => $doc) {
            if ($doc['required'] && ! $this->{$key}) {
                $missing[$key] = $doc['label'];
            }
        }

        return $missing;
    }

    /** Who an emergency contact can be (Account page dropdown). */
    public const RELATIONSHIPS = ['Mother', 'Father', 'Guardian', 'Sibling', 'Spouse', 'Relative', 'Other'];

    /**
     * New accounts have no name until they fill in the Account page. Anywhere a name is shown,
     * fall back to the first part of the email ("kobe" for kobe@gmail.com).
     * The real (possibly empty) value is $user->getRawOriginal('name').
     */
    protected function name(): Attribute
    {
        return Attribute::get(function ($value) {
            if (filled($value)) {
                return $value;
            }
            $email = $this->attributes['email'] ?? null;

            return $email ? \Illuminate\Support\Str::before($email, '@') : 'User #' . ($this->attributes['user_id'] ?? '?');
        });
    }

    /** Age in years from the birthday (or the old age column for older accounts). */
    public function ageYears(): ?int
    {
        return $this->birthday ? (int) $this->birthday->age : ($this->attributes['age'] ?? null);
    }

    /** Name, birthday and contact number are filled in (needed before applying for a room). */
    public function hasCompleteProfile(): bool
    {
        return filled($this->getRawOriginal('name')) && $this->birthday !== null && filled($this->contact_number);
    }

    /**
     * Who may open this user's private files (valid ID): the user, and a landlord/sublessor
     * who is this tenant's landlord right now (an Active contract in one of their rooms), or one of whose
     * rooms this tenant has an open application to (Waiting or Verified). A Rejected or Cancelled
     * application, or a contract that ended, no longer gives access.
     */
    public function privateFilesVisibleTo(User $viewer): bool
    {
        // Admins are not on this list (Phase A, need-to-know): they never check tenants' IDs.
        if ((int) $viewer->user_id === (int) $this->user_id) {
            return true;
        }
        if (! $viewer->isOwner()) {
            return false;
        }
        $mine = fn ($q) => $q->where('owner_id', $viewer->user_id);

        return $this->tenancies()->where('status', 'Active')->whereHas('room', $mine)->exists()
            || $this->applications()->whereIn('status', RoomApplication::ACTIVE)->whereHas('room', $mine)->exists();
    }

    /** Name of the page this user lands on after login (same rules as oopPHP::login()). */
    public function homeRoute(): string
    {
        return match ($this->role) {
            'admin' => 'admin.dashboard',
            'landlord', 'sublessor' => 'landlord.dashboard',   // sublessors also rent out rooms
            'tenant' => 'tenant.dashboard',
            default => 'home',
        };
    }

    /** Landlords and sublessors both rent out rooms and use the same dashboard. */
    public function isOwner(): bool
    {
        return in_array($this->role, ['landlord', 'sublessor'], true);
    }

    /** Web address of the profile picture, or null when there is none. */
    public function photoUrl(): ?string
    {
        return $this->profile_photo ? \App\Support\RoomPhotos::url($this->profile_photo) : null;
    }

    /** Up to two letters for the round placeholder when there is no picture ("Kobe Bryant" → "KB"). */
    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $letters = array_map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)), array_slice(array_filter($parts), 0, 2));

        return implode('', $letters) ?: '?';
    }

    /** A landlord or sublessor whose rooms are public: documents approved by an admin, not suspended (Room::scopeFromApprovedOwner). */
    public function canListRooms(): bool
    {
        return (bool) $this->verified && $this->account_suspended_at === null;
    }

    /**
     * Accounts the admin may approve or reject (Verifications): only landlords and sublessors, once they uploaded at
     * least one verification document, or who were approved without documents (listed before document checks).
     * Tenants are never reviewed by admins (Phase A, security review H1): there is nothing of theirs to check.
     */
    public function scopeReviewable(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereIn('role', ['landlord', 'sublessor'])
            ->where(function ($q) {
                foreach (array_keys(self::OWNER_DOCUMENTS) as $doc) {
                    $q->orWhereNotNull($doc);
                }
                $q->orWhereNotNull('approved_without_documents_at');
            });
    }

    /** Business permit review: none (not uploaded), pending, approved or rejected. */
    public function permitStatus(): string
    {
        return match (true) {
            ! $this->business_permit => 'none',
            (bool) $this->verified => 'approved',
            $this->verification_rejected_at !== null => 'rejected',
            default => 'pending',
        };
    }

    /** Rooms this user owns as a landlord. */
    public function ownedRooms(): HasMany
    {
        return $this->hasMany(Room::class, 'owner_id', 'user_id');
    }

    /** Rental contracts of this user (rows in `tenants`). */
    public function tenancies(): HasMany
    {
        return $this->hasMany(Tenancy::class, 'user_id', 'user_id');
    }

    /**
     * Every room this user rents right now (Active contracts), oldest start first. Phase B: one account may rent
     * several rooms at once (never the same room twice at once); there is no single "the" tenancy any more.
     */
    public function activeTenancies(): HasMany
    {
        return $this->tenancies()->where('status', 'Active')->orderBy('start_date')->orderBy('tenant_id');
    }

    /** A landlord's own contract format (empty until they save one on the Contract page). */
    public function contractTemplate(): HasOne
    {
        return $this->hasOne(ContractTemplate::class, 'user_id', 'user_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(RoomApplication::class, 'user_id', 'user_id');
    }

    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class, 'tenant_id', 'user_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'user_id', 'user_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'user_id', 'user_id');
    }
}
