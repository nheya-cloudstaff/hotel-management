<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bookings reuse guests by name (firstOrCreate), so names must be unique at the database level.
 * Existing duplicates are merged into the oldest guest first. Grouping and matching on the column itself
 * uses its collation, i.e. exactly the equality the unique index will enforce.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $duplicates = DB::table('guests')
                ->selectRaw('MIN(id) as keep_id')
                ->groupBy('name')
                ->havingRaw('COUNT(*) > 1')
                ->pluck('keep_id');

            foreach ($duplicates as $keepId) {
                $name = DB::table('guests')->where('id', $keepId)->value('name');
                $merged = DB::table('guests')->where('name', $name)->where('id', '!=', $keepId)->pluck('id');

                DB::table('reservations')->whereIn('guest_id', $merged)->update(['guest_id' => $keepId]);
                DB::table('guests')->whereIn('id', $merged)->delete();
            }
        });

        // Add the unique index before dropping the plain one, so a failure leaves the table indexed and the migration re-runnable.
        Schema::table('guests', fn (Blueprint $table) => $table->unique('name'));
        Schema::table('guests', fn (Blueprint $table) => $table->dropIndex(['name']));
    }

    /**
     * Restores the plain index; merged guests are not restored.
     */
    public function down(): void
    {
        Schema::table('guests', fn (Blueprint $table) => $table->index('name'));
        Schema::table('guests', fn (Blueprint $table) => $table->dropUnique(['name']));
    }
};
