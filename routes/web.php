<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\StreamController;
use App\Http\Controllers\TrimController;
use App\Http\Controllers\YouTubeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AccountController::class, 'login'])->name('login');
    Route::post('/login', [AccountController::class, 'authenticate'])->middleware('throttle:6,1');
    Route::post('/setup', [AccountController::class, 'setup'])->middleware('throttle:6,1')->name('setup');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/', [ReviewController::class, 'index'])->name('dashboard');
    Route::controller(YouTubeController::class)->group(function (): void {
        Route::post('/youtube/connect', 'connect');
        Route::get('/youtube/callback', 'callback');
        Route::post('/youtube/disconnect', 'disconnect');
        Route::put('/settings/youtube', 'settings');
        Route::post('/clips/{clip}/upload', 'upload');
        Route::get('/statistics', 'statistics')->name('statistics');
        Route::get('/published', 'index')->name('published');
        Route::post('/youtube/sync', 'sync')->middleware('throttle:5,1');
        Route::post('/publications/{publication}/inspect', 'inspect');
        Route::post('/publications/{publication}/retry', 'retry');
    });
    Route::patch('/clips/{clip}/trim', TrimController::class);
    Route::get('/coverage', [ReviewController::class, 'coverage']);
    Route::get('/queue', [ReviewController::class, 'queue'])->name('queue');
    Route::patch('/clips/{clip}/decision', [ReviewController::class, 'decide']);
    Route::patch('/clips/{clip}/title', [ReviewController::class, 'title']);
    Route::get('/clips/{clip}/download', [ReviewController::class, 'download']);
    Route::put('/settings/ai', [IntegrationController::class, 'ai']);
    Route::put('/settings/storage', [AccountController::class, 'storage']);
    Route::post('/archives/{vod}', [StreamController::class, 'archive'])->whereNumber('vod');
    Route::post('/streams/{stream}/generate', [StreamController::class, 'generate']);
    Route::put('/settings/twitch', [AccountController::class, 'twitch']);
    Route::get('/streams', [StreamController::class, 'index'])->name('streams');
    Route::get('/streams/{stream}', [StreamController::class, 'show'])->name('streams.show');
    Route::post('/streams', [StreamController::class, 'store']);
    Route::post('/streams/{stream}/retry', [StreamController::class, 'retry']);
    Route::delete('/streams/{stream}', [StreamController::class, 'destroy']);
    Route::get('/clips/{clip}/thumbnail', [StreamController::class, 'thumbnail']);
    Route::get('/clips/{clip}', [StreamController::class, 'video']);
    Route::view('/settings', 'settings')->name('settings');
    Route::put('/settings', [AccountController::class, 'update']);
    Route::post('/logout', [AccountController::class, 'logout'])->name('logout');
});
