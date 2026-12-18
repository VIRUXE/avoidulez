<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CameraApiController;
use App\Http\Controllers\LocalAuthController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'planner')->name('planner');

Route::get('/api/cameras', CameraApiController::class)->name('api.cameras');

Route::get('/sign-in', [AuthController::class, 'show'])->name('sign-in');
Route::post('/sign-out', [AuthController::class, 'signOut'])->name('sign-out');
Route::get('/auth/{provider}/redirect', [AuthController::class, 'redirect'])
    ->whereIn('provider', ['google', 'facebook'])->name('auth.redirect');
Route::get('/auth/{provider}/callback', [AuthController::class, 'callback'])
    ->whereIn('provider', ['google', 'facebook'])->name('auth.callback');

// Development only: the controller answers 404 unless the app is running locally.
Route::post('/auth/local/{role}', LocalAuthController::class)
    ->whereIn('role', ['user', 'admin'])->name('auth.local');
