<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_events', function (Blueprint $table) {
            $table->string('direction', 16)->default('outbound')->after('id');
            // Suitescape PH's event id: a repeated delivery of the same event is recognised and ignored.
            $table->string('external_event_id', 100)->nullable()->unique()->after('direction');
            $table->string('external_reference', 100)->nullable()->index()->after('external_event_id');
            $table->json('payload')->nullable()->after('room_type_id');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->string('external_reference', 100)->nullable()->unique()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['external_reference']);
            $table->dropColumn('external_reference');
        });

        Schema::table('sync_events', function (Blueprint $table) {
            $table->dropUnique(['external_event_id']);
            $table->dropIndex(['external_reference']);
            $table->dropColumn(['direction', 'external_event_id', 'external_reference', 'payload']);
        });
    }
};
