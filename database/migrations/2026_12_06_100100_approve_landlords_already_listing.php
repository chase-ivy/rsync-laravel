<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * From Phase A on, a room is public only when its landlord is approved by an admin (users.verified = true) and not
 * suspended (App\Models\Room::scopeFromApprovedOwner). Before this, landlords were never reviewed unless they
 * uploaded a business permit, so every landlord who already lists rooms would disappear from the site at once.
 *
 * This one-time step keeps those listings up: a landlord or sublessor who owns at least one room today, was never
 * rejected and is not suspended, is marked approved, with approved_without_documents_at set so admins can see who
 * was approved this way (Admin > Verifications > "Approved before document checks") and take it back.
 * New landlords after this need an admin's approval of their documents.
 * Only touches rows that match; running it twice changes nothing more. Rolling back undoes exactly these rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'approved_without_documents_at')) {
            return;
        }
        DB::table('users')
            ->whereIn('role', ['landlord', 'sublessor'])
            ->where(fn ($q) => $q->where('verified', false)->orWhereNull('verified'))
            ->whereNull('verification_rejected_at')
            ->whereNull('account_suspended_at')
            ->whereNull('approved_without_documents_at')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('rooms')->whereColumn('rooms.owner_id', 'users.user_id'))
            ->update(['verified' => true, 'approved_without_documents_at' => now()]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'approved_without_documents_at')) {
            DB::table('users')->whereNotNull('approved_without_documents_at')
                ->update(['verified' => false, 'approved_without_documents_at' => null]);
        }
    }
};
