<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('location');
            $table->string('timezone');
            $table->char('currency', 3);
            $table->string('check_in_time', 5);
            $table->string('checkout_time', 5);
            $table->boolean('notify_new_bookings');
            $table->boolean('notify_housekeeping_updates');
            $table->boolean('notify_sync_exceptions');
            $table->date('business_date');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
