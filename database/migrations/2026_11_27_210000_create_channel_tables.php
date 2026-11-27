<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_settings', function (Blueprint $table) {
            $table->id();
            $table->string('base_url')->nullable();
            $table->text('api_key')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });

        // The single settings row exists from the start, so concurrent first requests never create two.
        DB::table('channel_settings')->insert(['enabled' => false, 'created_at' => now(), 'updated_at' => now()]);

        Schema::table('room_types', function (Blueprint $table) {
            $table->string('listing_id', 64)->nullable()->unique()->after('base_rate');
        });

        Schema::create('sync_events', function (Blueprint $table) {
            $table->id();
            $table->string('event', 64);
            $table->foreignId('room_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 32);
            $table->unsignedInteger('attempts')->default(0);
            // Token of the job chain allowed to push this event; a manual retry replaces it so older queued jobs stand down.
            $table->uuid('job_token')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_events');
        Schema::table('room_types', function (Blueprint $table) {
            $table->dropUnique(['listing_id']);
            $table->dropColumn('listing_id');
        });
        Schema::dropIfExists('channel_settings');
    }
};
