<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->date('business_date')->unique();
            $table->unsignedInteger('physical_rooms');
            $table->unsignedInteger('sellable_rooms');
            $table->unsignedInteger('rooms_occupied');
            $table->unsignedInteger('arrivals');
            $table->unsignedInteger('departures');
            $table->unsignedBigInteger('payments_taken');
            // Highest folio entry id counted; the next report counts payments after it, so each payment lands in exactly one day.
            $table->unsignedBigInteger('last_folio_entry_id')->default(0);
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_reports');
    }
};
