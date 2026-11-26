<?php

use App\Enums\Module;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ModulePlaceholderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('/', HomeController::class)->name('home');

    foreach (Module::cases() as $module) {
        Route::get($module->value, ModulePlaceholderController::class)
            ->defaults('module', $module->value)
            ->middleware('module:'.$module->value)
            ->name($module->value);
    }
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
