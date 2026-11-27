<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\CashieringController;
use App\Http\Controllers\ChannelManagerController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HousekeepingController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\NightAuditController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PropertySettingsController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ReservationStayController;
use App\Http\Controllers\RoomsRatesController;
use App\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::get('overview', OverviewController::class)->middleware('module:overview')->name('overview');

    Route::middleware('module:property-settings')->group(function () {
        Route::get('property-settings', [PropertySettingsController::class, 'show'])->name('property-settings');
        Route::put('property-settings', [PropertySettingsController::class, 'update'])->name('property-settings.update');
    });

    Route::middleware('module:rooms-rates')->group(function () {
        Route::get('rooms-rates', [RoomsRatesController::class, 'index'])->name('rooms-rates');
        Route::put('room-types/{roomType}/rate', [RoomsRatesController::class, 'updateRate'])->name('room-types.rate.update');
    });

    Route::middleware('module:reservations')->group(function () {
        Route::get('reservations', [ReservationController::class, 'index'])->name('reservations');
        Route::post('reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::get('reservations/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');
        Route::put('reservations/{reservation}', [ReservationController::class, 'update'])->name('reservations.update');
        Route::post('reservations/{reservation}/check-in', [ReservationStayController::class, 'checkIn'])->name('reservations.check-in');
        Route::post('reservations/{reservation}/check-out', [ReservationStayController::class, 'checkOut'])->name('reservations.check-out');
        Route::post('reservations/{reservation}/cancel', [ReservationStayController::class, 'cancel'])->name('reservations.cancel');
    });

    Route::middleware('module:cashiering')->group(function () {
        Route::get('cashiering', [CashieringController::class, 'index'])->name('cashiering');
        Route::get('cashiering/{reservation}', [CashieringController::class, 'show'])->name('cashiering.show');
        Route::post('cashiering/{reservation}/payments', [CashieringController::class, 'storePayment'])->name('cashiering.payments.store');
    });

    Route::middleware('module:housekeeping')->group(function () {
        Route::get('housekeeping', [HousekeepingController::class, 'index'])->name('housekeeping');
        Route::put('rooms/{room}/readiness', [HousekeepingController::class, 'updateReadiness'])->name('rooms.readiness.update');
        Route::put('rooms/{room}/housekeeper', [HousekeepingController::class, 'assign'])->name('rooms.housekeeper.update');
    });

    Route::middleware('module:maintenance')->group(function () {
        Route::get('maintenance', [MaintenanceController::class, 'index'])->name('maintenance');
        Route::post('work-orders', [MaintenanceController::class, 'store'])->name('work-orders.store');
        Route::post('work-orders/{workOrder}/clear', [MaintenanceController::class, 'clear'])->name('work-orders.clear');
    });

    Route::middleware('module:guests')->group(function () {
        Route::get('guests', [GuestController::class, 'index'])->name('guests');
        Route::get('guests/{guest}', [GuestController::class, 'show'])->name('guests.show');
        Route::put('guests/{guest}', [GuestController::class, 'update'])->name('guests.update');
    });

    Route::middleware('module:night-audit')->group(function () {
        Route::get('night-audit', [NightAuditController::class, 'index'])->name('night-audit');
        Route::post('night-audit/close', [NightAuditController::class, 'close'])->name('night-audit.close');
        Route::post('night-audit/arrivals/{reservation}/no-show', [NightAuditController::class, 'noShow'])->name('night-audit.no-show');
    });

    Route::middleware('module:reports')->group(function () {
        Route::get('reports', [ReportController::class, 'index'])->name('reports');
        Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    });

    Route::middleware('module:channel-manager')->group(function () {
        Route::get('channel-manager', [ChannelManagerController::class, 'index'])->name('channel-manager');
        Route::put('channel-manager/settings', [ChannelManagerController::class, 'updateSettings'])->name('channel-manager.settings');
        Route::put('room-types/{roomType}/listing', [ChannelManagerController::class, 'updateListing'])->name('room-types.listing.update');
        Route::post('sync-events/{syncEvent}/retry', [ChannelManagerController::class, 'retry'])->name('sync-events.retry');
    });

    Route::middleware('module:staff')->group(function () {
        Route::get('staff', [StaffController::class, 'index'])->name('staff');
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
        Route::put('staff/{user}/role', [StaffController::class, 'updateRole'])->name('staff.role');
        Route::post('staff/{user}/deactivate', [StaffController::class, 'deactivate'])->name('staff.deactivate');
        Route::post('staff/{user}/reactivate', [StaffController::class, 'reactivate'])->name('staff.reactivate');
        Route::get('staff/activity', [ActivityLogController::class, 'index'])->name('staff.activity');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
