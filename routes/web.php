<?php

use App\Http\Controllers\CoordinatorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LogoutUserController;
use App\Http\Controllers\SsoLoginController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoteController;
use App\Http\Controllers\VotingSimulationController;
use App\Http\Middleware\CheckVoterStatus;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsKorti;
use App\Http\Middleware\OauthLoginCheck;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [DashboardController::class, 'showHomepage'])->name('home');

Route::get('/closing', fn () => Inertia::render('Closing'))->name('closing');

// Students sign in through the campus SSO; PEMIRA holds no student passwords.
Route::prefix('/auth')->group(function () {
    Route::get('/redirect', [SsoLoginController::class, 'redirect'])->name('auth.redirect');
    Route::get('/callback', [SsoLoginController::class, 'callback'])->name('auth.callback');
});

Route::middleware(OauthLoginCheck::class)->group(function () {
    Route::get('dashboard', [UserController::class, 'dashboard'])->name('dashboard');

    Route::get('koordinator', [CoordinatorController::class, 'index'])
        ->middleware(EnsureUserIsKorti::class)
        ->name('koordinator');

    Route::middleware(CheckVoterStatus::class)->group(function () {
        Route::get('guide', fn () => Inertia::render('TourGuide'))->name('guide');

        Route::get('voting', [VoteController::class, 'getCandidates'])->name('voting');

        Route::post('/vote/submit', [VoteController::class, 'submitVote'])->name('vote.submit');
    });
});

// Admin rehearsal of a chosen student's ballot. The admin stays signed in as
// themselves: these routes render someone else's ballot, they never become that
// student. The write is real but runs inside a transaction that is rolled back,
// so a simulation leaves no vote, no ballot and no tally behind.
Route::middleware([OauthLoginCheck::class, EnsureUserIsAdmin::class])
    ->prefix('simulasi')
    ->name('simulation.')
    ->group(function () {
        Route::get('/{voter}/voting', [VotingSimulationController::class, 'show'])->name('voting');
        Route::post('/{voter}/kirim', [VotingSimulationController::class, 'submit'])->name('submit');
        Route::get('/{voter}/hasil', [VotingSimulationController::class, 'result'])->name('result');
    });

Route::post('/logout', [LogoutUserController::class, 'logout'])->name('logout');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
