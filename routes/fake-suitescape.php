<?php

use App\Http\Controllers\Fake\FakeSuitescapeController;
use Illuminate\Support\Facades\Route;

Route::put('v1/listings/{listingId}/{resource}', FakeSuitescapeController::class)
    ->whereIn('resource', ['availability', 'rate'])
    ->name('push');
