<?php

use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\CashieringController;
use App\Http\Controllers\Api\V1\ChannelManagerController;
use App\Http\Controllers\Api\V1\GuestController;
use App\Http\Controllers\Api\V1\HousekeepingController;
use App\Http\Controllers\Api\V1\MaintenanceController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NightAuditController;
use App\Http\Controllers\Api\V1\OverviewController;
use App\Http\Controllers\Api\V1\PropertySettingsController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReservationController;
use App\Http\Controllers\Api\V1\ReservationStayController;
use App\Http\Controllers\Api\V1\RoomsRatesController;
use App\Http\Controllers\Api\V1\StaffController;
use Illuminate\Support\Facades\Route;

// Registered under /api/v1 (bootstrap/app.php). Bearer tokens only: no session, cookies or CSRF.
// Per-IP cap on top of LoginRequest's per-email throttle, so one client can't spray many accounts.
Route::post('auth/tokens', [AuthTokenController::class, 'store'])->middleware('throttle:api-sign-in')->name('api.tokens.store');

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->name('api.')->group(function () {
    Route::get('me', MeController::class)->name('me');

    Route::get('auth/tokens', [AuthTokenController::class, 'index'])->name('tokens.index');
    Route::delete('auth/tokens/current', [AuthTokenController::class, 'destroyCurrent'])->name('tokens.destroy-current');
    Route::delete('auth/tokens/{token}', [AuthTokenController::class, 'destroy'])->whereNumber('token')->name('tokens.destroy');

    Route::middleware('module:reservations')->group(function () {
        Route::get('reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::post('reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::get('reservations/calendar', [ReservationController::class, 'calendar'])->name('reservations.calendar');
        Route::get('reservations/{reservation}', [ReservationController::class, 'show'])->whereNumber('reservation')->name('reservations.show');
        Route::put('reservations/{reservation}', [ReservationController::class, 'update'])->whereNumber('reservation')->name('reservations.update');
        Route::post('reservations/{reservation}/check-in', [ReservationStayController::class, 'checkIn'])->whereNumber('reservation')->name('reservations.check-in');
        Route::post('reservations/{reservation}/check-out', [ReservationStayController::class, 'checkOut'])->whereNumber('reservation')->name('reservations.check-out');
        Route::post('reservations/{reservation}/cancel', [ReservationStayController::class, 'cancel'])->whereNumber('reservation')->name('reservations.cancel');
    });

    Route::middleware('module:cashiering')->group(function () {
        Route::get('folios', [CashieringController::class, 'index'])->name('folios.index');
        Route::get('folios/{reservation}', [CashieringController::class, 'show'])->whereNumber('reservation')->name('folios.show');
        Route::post('folios/{reservation}/payments', [CashieringController::class, 'storePayment'])->whereNumber('reservation')->name('folios.payments.store');
    });

    Route::middleware('module:housekeeping')->group(function () {
        Route::get('housekeeping/rooms', [HousekeepingController::class, 'index'])->name('housekeeping.rooms.index');
        Route::put('rooms/{room}/readiness', [HousekeepingController::class, 'updateReadiness'])->whereNumber('room')->name('rooms.readiness.update');
        Route::put('rooms/{room}/housekeeper', [HousekeepingController::class, 'assign'])->whereNumber('room')->name('rooms.housekeeper.update');
    });

    Route::middleware('module:maintenance')->group(function () {
        Route::get('work-orders', [MaintenanceController::class, 'index'])->name('work-orders.index');
        Route::post('work-orders', [MaintenanceController::class, 'store'])->name('work-orders.store');
        Route::post('work-orders/{workOrder}/clear', [MaintenanceController::class, 'clear'])->whereNumber('workOrder')->name('work-orders.clear');
    });

    Route::middleware('module:guests')->group(function () {
        Route::get('guests', [GuestController::class, 'index'])->name('guests.index');
        Route::get('guests/{guest}', [GuestController::class, 'show'])->whereNumber('guest')->name('guests.show');
        Route::put('guests/{guest}', [GuestController::class, 'update'])->whereNumber('guest')->name('guests.update');
    });

    Route::middleware('module:rooms-rates')->group(function () {
        Route::get('rooms', [RoomsRatesController::class, 'rooms'])->name('rooms.index');
        Route::get('room-types', [RoomsRatesController::class, 'roomTypes'])->name('room-types.index');
        Route::put('room-types/{roomType}/rate', [RoomsRatesController::class, 'updateRate'])->whereNumber('roomType')->name('room-types.rate.update');
    });

    Route::middleware('module:property-settings')->group(function () {
        Route::get('property', [PropertySettingsController::class, 'show'])->name('property.show');
        Route::put('property', [PropertySettingsController::class, 'update'])->name('property.update');
    });

    Route::get('overview', OverviewController::class)->middleware('module:overview')->name('overview');

    Route::middleware('module:night-audit')->group(function () {
        Route::get('night-audit', [NightAuditController::class, 'index'])->name('night-audit.index');
        Route::post('night-audit/close', [NightAuditController::class, 'close'])->name('night-audit.close');
        Route::post('reservations/{reservation}/no-show', [NightAuditController::class, 'noShow'])->whereNumber('reservation')->name('reservations.no-show');
    });

    Route::middleware('module:reports')->group(function () {
        Route::get('reports/daily', [ReportController::class, 'index'])->name('reports.daily.index');
        Route::get('reports/daily/{date}', [ReportController::class, 'show'])->name('reports.daily.show');
        Route::get('reports/daily/{date}/export', [ReportController::class, 'export'])->name('reports.daily.export');
    });

    Route::middleware('module:channel-manager')->group(function () {
        Route::get('channel', [ChannelManagerController::class, 'show'])->name('channel.show');
        Route::put('channel/settings', [ChannelManagerController::class, 'updateSettings'])->name('channel.settings.update');
        Route::put('room-types/{roomType}/listing', [ChannelManagerController::class, 'updateListing'])->whereNumber('roomType')->name('room-types.listing.update');
        Route::post('sync-events/{syncEvent}/retry', [ChannelManagerController::class, 'retry'])->whereNumber('syncEvent')->name('sync-events.retry');
    });

    Route::middleware('module:staff')->group(function () {
        Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
        Route::get('activity', [StaffController::class, 'activity'])->name('activity.index');
        Route::put('staff/{user}/role', [StaffController::class, 'updateRole'])->whereNumber('user')->name('staff.role');
        Route::post('staff/{user}/deactivate', [StaffController::class, 'deactivate'])->whereNumber('user')->name('staff.deactivate');
        Route::post('staff/{user}/reactivate', [StaffController::class, 'reactivate'])->whereNumber('user')->name('staff.reactivate');
    });
});
