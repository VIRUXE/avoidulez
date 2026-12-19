<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CameraApiController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\LocalAuthController;
use App\Http\Controllers\PlannerStatController;
use App\Http\Controllers\RecheckController;
use App\Http\Controllers\SubmissionController;
use App\Http\Middleware\FeedCors;
use Illuminate\Support\Facades\Route;

Route::view('/', 'planner')->name('planner');
Route::view('/about', 'about')->name('about');
Route::view('/privacy', 'privacy')->name('privacy');

Route::get('/sitemap.xml', fn () => response(
    '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
    .collect(['planner', 'about', 'privacy'])->map(fn ($r) => '  <url><loc>'.e(route($r)).'</loc></url>')->implode("\n")
    ."\n</urlset>\n",
    200,
    ['Content-Type' => 'application/xml']
))->name('sitemap');

Route::get('/api/cameras', CameraApiController::class)->name('api.cameras');
Route::post('/api/stats', PlannerStatController::class)->middleware('throttle:30,1')->name('api.stats');

// The scanner's endpoint. The preflight carries no token, so it answers
// without going near the controller.
Route::post('/api/feeds', FeedController::class)
    ->middleware(['throttle:60,1', FeedCors::class])
    ->name('api.feeds');
Route::options('/api/feeds', fn () => response('', 204))
    ->middleware(FeedCors::class);

// TEMPORARY probe — remove after diagnosing the php-fpm JSON body.
Route::match(['get', 'post'], '/probe-ulez', function (Illuminate\Http\Request $request) {
    return response()->json([
        'server_ct' => $_SERVER['CONTENT_TYPE'] ?? null,
        'server_cl' => $_SERVER['CONTENT_LENGTH'] ?? null,
        'isJson' => $request->isJson(),
        'post' => $request->post(),
        'input' => $request->getContent(),
        'all' => $request->all(),
    ]);
})->name('probe-ulez');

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
