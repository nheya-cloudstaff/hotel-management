<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['properties', 'channel_settings'];

    /**
     * Every row gets the same unique value, so two concurrent first requests can't both create a settings row
     * (two property rows would split the business date between the night audit and everything else). The
     * losing insert hits the index and the model's current() re-reads the winner's row.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            // Keep the oldest row if the race this guards against already happened.
            $keep = DB::table($table)->min('id');

            if ($keep !== null) {
                DB::table($table)->where('id', '!=', $keep)->delete();
            }

            Schema::table($table, function (Blueprint $table) {
                $table->boolean('singleton')->default(true)->unique()->after('id');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropUnique(['singleton']);
                $table->dropColumn('singleton');
            });
        }
    }
};
