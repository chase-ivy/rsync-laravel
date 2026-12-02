<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the lookups every page does (add-only; existing data is not touched):
 * open slots / occupants per room, the cover photo per room, unread notices, payment totals,
 * the admin lists' sort orders and "everyone with the tenant role".
 * An index that already exists (e.g. added by hand in Supabase) is skipped.
 */
return new class extends Migration
{
    /** table => [index name => columns] */
    private const INDEXES = [
        'tenants' => [
            'tenants_room_id_status_index' => ['room_id', 'status'],
            'tenants_user_id_status_index' => ['user_id', 'status'],
        ],
        'room_images' => [
            'room_images_room_id_sort_order_image_id_index' => ['room_id', 'sort_order', 'image_id'],
        ],
        'notifications' => [
            'notifications_notifiable_read_at_index' => ['notifiable_type', 'notifiable_id', 'read_at'],
        ],
        'payments' => [
            'payments_status_date_index' => ['status', 'date'],
            'payments_user_id_status_index' => ['user_id', 'status'],
        ],
        'maintenance_requests' => [
            'maintenance_requests_status_submitted_at_index' => ['status', 'submitted_at'],
        ],
        'users' => [
            'users_role_index' => ['role'],
        ],
        'transactions' => [
            'transactions_date_index' => ['date'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                if (! Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
