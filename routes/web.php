<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GroupManageController;
use App\Http\Controllers\PublicRallyController;
use App\Http\Controllers\RallyManageController;
use App\Http\Controllers\SeriesManageController;
use App\Services\DbWakeService;
use Illuminate\Support\Facades\Route;

// Database wake-up probe, polled by the waiting page (EnsureDatabaseIsAwake)
Route::get('/__db-wake', function (DbWakeService $wake) {
    return response()->json(['ready' => $wake->probe()]);
})->middleware('throttle:60,1')->name('db.wake');

// Public pages
Route::get('/', [PublicRallyController::class, 'home'])->name('home');
Route::get('/privacy', [PublicRallyController::class, 'privacy'])->name('privacy');
Route::get('/groups/{group:slug}', [PublicRallyController::class, 'showGroup'])->name('groups.show');
Route::get('/series/{series:slug}', [PublicRallyController::class, 'showSeries'])->name('series.show');
Route::get('/rallies/{rally:slug}', [PublicRallyController::class, 'showRally'])->name('rallies.show');
Route::get('/rallies/{rally:slug}/participants', [PublicRallyController::class, 'rallyParticipants'])->middleware('throttle:120,1')->name('rallies.participants.index');
Route::get('/rallies/{rally:slug}/locations/{location}/checkins', [PublicRallyController::class, 'locationCheckins'])->middleware('throttle:120,1')->name('rallies.locations.checkins.index');
Route::get('/rallies/{rally:slug}/participants/{user:handle}', [PublicRallyController::class, 'showParticipant'])->name('rallies.participants.show')->withoutScopedBindings();

// Authentication (OAuth + Local Dev Login only; email/password auth removed)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/dev-login', [AuthController::class, 'devLogin'])->middleware('throttle:20,1')->name('dev.login');
    Route::get('/auth/google/redirect', [AuthController::class, 'redirectToGoogle'])->middleware('throttle:20,1')->name('auth.google.redirect');
    Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->middleware('throttle:20,1')->name('auth.google.callback');
    Route::get('/auth/github/redirect', [AuthController::class, 'redirectToGithub'])->middleware('throttle:20,1')->name('auth.github.redirect');
    Route::get('/auth/github/callback', [AuthController::class, 'handleGithubCallback'])->middleware('throttle:20,1')->name('auth.github.callback');
});

// Authenticated user routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/profile', [AuthController::class, 'editProfile'])->name('profile.edit');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');

    // Player actions (login required)
    Route::post('/rallies/{rally:slug}/join', [PublicRallyController::class, 'joinRally'])->middleware('throttle:30,1')->name('rallies.join');
    Route::post('/rallies/{rally:slug}/archive', [DashboardController::class, 'toggleArchive'])->name('rallies.archive');
    Route::post('/rallies/{rally:slug}/locations/{location}/checkin', [PublicRallyController::class, 'checkin'])->middleware('throttle:30,1')->name('rallies.checkin');
    Route::get('/rallies/{rally:slug}/certificate', [PublicRallyController::class, 'certificate'])->name('rallies.certificate');

    // Participant My Page (参加型)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/map', [DashboardController::class, 'stampMap'])->name('dashboard.map');

    // Creator, Group & Admin management (管理系)
    Route::prefix('my')->name('my.')->group(function () {
        Route::get('/', [DashboardController::class, 'manage'])->name('index');
        Route::post('/admins', [DashboardController::class, 'grantAdmin'])->name('admins.store');
        Route::delete('/admins/{user}', [DashboardController::class, 'revokeAdmin'])->name('admins.destroy');

        Route::get('/groups', [GroupManageController::class, 'index'])->name('groups.index');
        Route::get('/groups/create', [GroupManageController::class, 'create'])->name('groups.create');
        Route::post('/groups', [GroupManageController::class, 'store'])->name('groups.store');
        Route::get('/groups/{group:slug}/edit', [GroupManageController::class, 'edit'])->name('groups.edit');
        Route::put('/groups/{group:slug}', [GroupManageController::class, 'update'])->name('groups.update');
        Route::post('/groups/{group:slug}/members', [GroupManageController::class, 'addMember'])->name('groups.members.store');
        Route::delete('/groups/{group:slug}/members/{user}', [GroupManageController::class, 'removeMember'])->name('groups.members.destroy');

        Route::get('/series/create', [SeriesManageController::class, 'create'])->name('series.create');
        Route::post('/series', [SeriesManageController::class, 'store'])->name('series.store');
        Route::get('/series/{series:slug}/edit', [SeriesManageController::class, 'edit'])->name('series.edit');
        Route::put('/series/{series:slug}', [SeriesManageController::class, 'update'])->name('series.update');

        Route::get('/rallies/geocode', [RallyManageController::class, 'geocode'])->name('rallies.geocode');
        Route::get('/rallies/create', [RallyManageController::class, 'create'])->name('rallies.create');
        Route::post('/rallies', [RallyManageController::class, 'store'])->name('rallies.store');
        Route::get('/rallies/{rally:slug}/edit', [RallyManageController::class, 'edit'])->name('rallies.edit');
        Route::put('/rallies/{rally:slug}', [RallyManageController::class, 'update'])->name('rallies.update');
        Route::delete('/rallies/{rally:slug}', [RallyManageController::class, 'destroy'])->name('rallies.destroy');

        Route::post('/rallies/{rally:slug}/locations', [RallyManageController::class, 'storeLocation'])->name('rallies.locations.store');
        Route::post('/rallies/{rally:slug}/locations/copy', [RallyManageController::class, 'copyLocation'])->name('rallies.locations.copy');
        Route::post('/rallies/{rally:slug}/locations/import', [RallyManageController::class, 'importLocations'])->name('rallies.locations.import');
        Route::get('/rallies/{rally:slug}/locations/import/template', [RallyManageController::class, 'downloadImportTemplate'])->name('rallies.locations.import.template');
        Route::put('/rallies/{rally:slug}/locations/{location}', [RallyManageController::class, 'updateLocation'])->name('rallies.locations.update');
        Route::delete('/rallies/{rally:slug}/locations/{location}', [RallyManageController::class, 'destroyLocation'])->name('rallies.locations.destroy');
    });
});
