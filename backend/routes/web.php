<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
    Route::post('/drops/{drop}/reserve', \App\Http\Controllers\ReserveController::class)->name('drops.reserve')->middleware('drop.idempotency');
});

require __DIR__.'/settings.php';
