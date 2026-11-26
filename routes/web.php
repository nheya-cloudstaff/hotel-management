<?php

use App\Enums\Module;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ModulePlaceholderController;
use App\Http\Controllers\PropertySettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::middleware('module:property-settings')->group(function () {
        Route::get('property-settings', [PropertySettingsController::class, 'show'])->name('property-settings');
        Route::put('property-settings', [PropertySettingsController::class, 'update'])->name('property-settings.update');
    });

    $builtModules = [Module::PropertySettings];

    foreach (Module::cases() as $module) {
        if (in_array($module, $builtModules, true)) {
            continue;
        }

        Route::get($module->value, ModulePlaceholderController::class)
            ->defaults('module', $module->value)
            ->middleware('module:'.$module->value)
            ->name($module->value);
    }
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
