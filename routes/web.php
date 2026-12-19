<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CameraApiController;
use App\Http\Controllers\LocalAuthController;
use App\Http\Controllers\RecheckController;
use App\Http\Controllers\SubmissionController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'planner')->name('planner');
Route::view('/about', 'about')->name('about');
Route::view('/privacy', 'privacy')->name('privacy');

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

Route::middleware('auth')->group(function () {
    Route::get('/my-submissions', [SubmissionController::class, 'index'])->name('submissions.index');
    Route::get('/cameras/report', [SubmissionController::class, 'create'])->name('submissions.create');
    Route::get('/cameras/recheck', [RecheckController::class, 'index'])->name('recheck.index');
    // Reached by going back from a near-me list, which was a POST.
    Route::redirect('/cameras/recheck/near', '/cameras/recheck');
    Route::post('/cameras/recheck/near', [RecheckController::class, 'near'])->name('recheck.near');
    Route::get('/cameras/{camera}/update', [SubmissionController::class, 'edit'])->name('submissions.edit');

    Route::middleware('not-banned')->group(function () {
        Route::post('/cameras/report', [SubmissionController::class, 'store'])->name('submissions.store');
        Route::post('/cameras/{camera}/check', [RecheckController::class, 'store'])->name('recheck.store');
        Route::post('/cameras/{camera}/update', [SubmissionController::class, 'update'])->name('submissions.update');
    });
});
