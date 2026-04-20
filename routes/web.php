<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\OAuth\DropboxOAuthController;
use App\Http\Controllers\OAuth\GoogleApiOAuthController;
use App\Http\Controllers\OAuth\VimeoOAuthController;
use Illuminate\Support\Facades\Route;

Route::middleware(['install.guest', 'throttle:20,1'])->prefix('install')->group(function (): void {
    Route::get('/', [InstallController::class, 'welcome'])->name('install.welcome');
    Route::get('/environment', [InstallController::class, 'environment'])->name('install.environment');
    Route::post('/environment', [InstallController::class, 'storeEnvironment'])->name('install.environment.store');
    Route::get('/account', [InstallController::class, 'account'])->name('install.account');
    Route::post('/account', [InstallController::class, 'storeAccount'])->name('install.account.store');
});

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('throttle:10,1')->group(function () {
    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
});

Route::middleware('auth')->group(function () {
    Route::get('/oauth/google/connect', [GoogleApiOAuthController::class, 'connect'])->name('oauth.google.connect');
    Route::get('/oauth/google/callback', [GoogleApiOAuthController::class, 'callback'])->name('oauth.google.callback');

    Route::get('/oauth/vimeo/connect', [VimeoOAuthController::class, 'connect'])->name('oauth.vimeo.connect');
    Route::get('/oauth/vimeo/callback', [VimeoOAuthController::class, 'callback'])->name('oauth.vimeo.callback');

    Route::get('/oauth/dropbox/connect', [DropboxOAuthController::class, 'connect'])->name('oauth.dropbox.connect');
    Route::get('/oauth/dropbox/callback', [DropboxOAuthController::class, 'callback'])->name('oauth.dropbox.callback');
});

Route::middleware(['feed.ip', 'throttle:feed-legacy'])->group(function (): void {
    Route::get('/feed/legacy', [FeedController::class, 'legacy'])->name('feed.legacy');
});

Route::middleware(['feed.ip', 'throttle:feed-show'])->group(function (): void {
    Route::get('/feed/{slug}', [FeedController::class, 'bySlug'])->name('feed.show');
});
