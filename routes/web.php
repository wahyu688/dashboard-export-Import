<?php

use App\Http\Controllers\AskController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RevisionController;
use App\Http\Controllers\TradeController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::post('/login/demo', [LoginController::class, 'demo'])->name('login.demo');
});

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('home');

    Route::get('/tanya', [AskController::class, 'create'])->name('ask.create');
    Route::post('/tanya', [AskController::class, 'store'])->middleware('throttle:ask')->name('ask.store');
    Route::get('/tanya/{question}', [AskController::class, 'show'])->name('ask.show');

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/data', [TradeController::class, 'index'])->name('trades.index');

    Route::middleware('can:submit-trades')->group(function () {
        Route::get('/data/tambah', [TradeController::class, 'create'])->name('trades.create');
        Route::post('/data', [TradeController::class, 'store'])->name('trades.store');
        Route::get('/data/{record}/revisi', [RevisionController::class, 'create'])->name('revisions.create');
        Route::post('/data/{record}/revisi', [RevisionController::class, 'store'])->name('revisions.store');

        Route::get('/upload', [UploadController::class, 'create'])->name('uploads.create');
        Route::post('/upload', [UploadController::class, 'store'])->name('uploads.store');
        Route::get('/upload/{batch}', [UploadController::class, 'show'])->name('uploads.show');
        Route::post('/upload/{batch}/kirim', [UploadController::class, 'commit'])->name('uploads.commit');
        Route::delete('/upload/{batch}', [UploadController::class, 'destroy'])->name('uploads.destroy');
    });

    Route::middleware('can:review-trades')->group(function () {
        Route::get('/verifikasi', [ReviewController::class, 'index'])->name('reviews.index');
        Route::post('/verifikasi/setujui', [ReviewController::class, 'approve'])->name('reviews.approve');
        Route::post('/verifikasi/tolak', [ReviewController::class, 'reject'])->name('reviews.reject');
        Route::get('/verifikasi/{version}', [ReviewController::class, 'show'])->name('reviews.show');
    });

    Route::get('/data/{record}', [TradeController::class, 'show'])
        ->middleware('can:view-unpublished')->name('trades.show');
});
