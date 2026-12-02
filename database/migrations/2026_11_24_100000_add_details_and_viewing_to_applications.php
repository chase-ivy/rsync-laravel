<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Applying for a room (Option C, "viewing request"):
 * - the tenant's short answers: move-in date, how long, how many people, best way to reach them, a note;
 * - a proposed viewing day and time that the landlord confirms or changes;
 * - a new status "Cancelled" (the tenant withdrew), next to Pending / Verified / Rejected.
 *
 * Additive only: every new column is nullable, so existing rows stay valid. The status column keeps
 * its values; only the list of allowed values grows (the check constraint on Postgres / SQLite, the enum on MySQL).
 */
return new class extends Migration
{
    private const OLD = ['Pending', 'Verified', 'Rejected'];

    private const NEW = ['Pending', 'Verified', 'Rejected', 'Cancelled'];

    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->date('move_in_date')->nullable();
            $table->string('stay_length', 20)->nullable();        // month, semester, school_year, longer
            $table->unsignedSmallInteger('people_count')->nullable();
            $table->string('contact_pref', 20)->nullable();       // call, text, email, messenger
            $table->text('note')->nullable();                     // up to 500 characters (checked by the app)
            $table->dateTime('viewing_at')->nullable();           // Asia/Manila, like the rest of the app
            $table->string('viewing_status', 20)->nullable();     // requested, confirmed, changed
            $table->string('viewing_proposed_by', 20)->nullable(); // tenant, landlord
        });

        $this->allowStatuses(self::NEW);
    }

    public function down(): void
    {
        // Cancelled rows can't go back into the old list of values: they become Rejected (closed either way).
        DB::table('applications')->where('status', 'Cancelled')->update(['status' => 'Rejected']);
        $this->allowStatuses(self::OLD);

        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['move_in_date', 'stay_length', 'people_count', 'contact_pref', 'note', 'viewing_at', 'viewing_status', 'viewing_proposed_by']);
        });
    }

    /** Changes the allowed values of applications.status without touching the data. */
    private function allowStatuses(array $values): void
    {
        $driver = DB::getDriverName();
        $list = implode(', ', array_map(fn ($v) => "'" . $v . "'", $values));

        if ($driver === 'pgsql') {
            // If an older database made status a native Postgres ENUM type, add the new values to that type
            // (adding a value never changes existing rows). Removing values isn't possible, so down() leaves them.
            $type = DB::selectOne(
                "SELECT t.typname FROM pg_attribute a
                 JOIN pg_class rel ON rel.oid = a.attrelid
                 JOIN pg_namespace nsp ON nsp.oid = rel.relnamespace
                 JOIN pg_type t ON t.oid = a.atttypid
                 WHERE rel.relname = 'applications' AND nsp.nspname = current_schema() AND a.attname = 'status' AND t.typtype = 'e'"
            );
            if ($type) {
                foreach ($values as $v) {
                    DB::statement('ALTER TYPE "' . str_replace('"', '""', $type->typname) . "\" ADD VALUE IF NOT EXISTS '{$v}'");
                }

                // The enum type already limits the values. A CHECK naming the new value would fail here,
                // because Postgres won't let a just-added enum value be used before the migration commits.
                return;
            }

            // Laravel's enum() on Postgres is varchar + a CHECK constraint (normally applications_status_check).
            // Drop every check constraint on this column, whatever its name, then add the new one.
            $names = DB::select(
                "SELECT con.conname FROM pg_constraint con
                 JOIN pg_class rel ON rel.oid = con.conrelid
                 JOIN pg_namespace nsp ON nsp.oid = rel.relnamespace
                 WHERE rel.relname = 'applications' AND nsp.nspname = current_schema() AND con.contype = 'c'
                   AND pg_get_constraintdef(con.oid) ILIKE '%status%'"
            );
            foreach ($names as $row) {
                DB::statement('ALTER TABLE applications DROP CONSTRAINT "' . str_replace('"', '""', $row->conname) . '"');
            }
            DB::statement("ALTER TABLE applications ADD CONSTRAINT applications_status_check CHECK (status IN ({$list}))");

            return;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE applications MODIFY status ENUM({$list}) NULL DEFAULT 'Pending'");

            return;
        }

        // SQLite: a check constraint can't be altered, so Laravel rebuilds the table (rows, indexes and keys are kept).
        Schema::table('applications', function (Blueprint $table) use ($values) {
            $table->enum('status', $values)->nullable()->default('Pending')->change();
        });
    }
};
