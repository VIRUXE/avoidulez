<?php

use App\Http\Controllers\CameraApiController;
use Illuminate\Support\Facades\Route;

Route::get('/api/cameras', CameraApiController::class)->name('api.cameras');
