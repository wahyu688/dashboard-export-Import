<?php

use App\Http\Controllers\Api\PublishedTradeController;
use Illuminate\Support\Facades\Route;

// Sengaja hanya baca. Perubahan data harus lewat pengajuan dan verifikasi di aplikasi web.
Route::middleware('throttle:api')->group(function () {
    Route::get('/trades', [PublishedTradeController::class, 'index'])->name('api.trades.index');
    Route::get('/trades/{id}', [PublishedTradeController::class, 'show'])->whereNumber('id')->name('api.trades.show');
});
