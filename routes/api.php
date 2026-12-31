<?php

use App\Http\Controllers\Admin\DatabaseController;
use App\Http\Controllers\Api\Admin\AdminAuthController;
use App\Http\Controllers\Api\Admin\JenisPenarikanController;
use App\Http\Controllers\Api\Admin\RequestPenarikanAdminController;
use App\Http\Controllers\Api\Admin\SantriController;
use App\Http\Controllers\Api\Admin\TransactionAdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RequestPenarikanController;
use App\Http\Controllers\Api\SaldoController;
use App\Http\Controllers\Api\TopUpController;
use App\Http\Controllers\Api\TransaksiController;
use App\Http\Controllers\Api\WaliSantriController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('admin')->group(function () {

    Route::get('/login', function () {
        return response()->json([
            'success' => false,
            'message' => 'Endpoint login admin hanya menerima POST dengan email dan password.',
        ], 405)->header('Allow', 'POST');
    });

    Route::post('/login', [AdminAuthController::class, 'login'])
        ->middleware('throttle:5,1');
    Route::post('/logout', [AdminAuthController::class, 'logout'])
        ->middleware('auth:sanctum');
    Route::get('/users', [AdminAuthController::class, 'users'])
        ->middleware('auth:sanctum');
    Route::get('/database', [DatabaseController::class, 'data'])
        ->middleware(['auth:sanctum', 'throttle:60,1']);
});

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/users', [AuthController::class, 'index']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/santri', [SantriController::class, 'index']);
    Route::post('/santri', [SantriController::class, 'store']);
    Route::put('/santri/{id}', [SantriController::class, 'update']);
    Route::delete('/santri/{id}', [SantriController::class, 'destroy']);
    Route::patch('/santri/{id}/status', [SantriController::class, 'updateStatus']);
    Route::get('/wali-santri', [WaliSantriController::class, 'index']);
    Route::get('/wali-santri/{id}', [WaliSantriController::class, 'show']);
    Route::get('/saldo', [SaldoController::class, 'index']);
    Route::get('/saldo/{saldoId}/details', [SaldoController::class, 'details']);
    Route::get('/topup', [TopUpController::class, 'index']);
    Route::post('/topup/digital', [TopUpController::class, 'storeDigital']);
    Route::post('/topup/manual', [TopUpController::class, 'storeManual']);
    Route::get('/transaksi', [TransaksiController::class, 'index']);
    Route::post('/transaksi/manual', [TransactionAdminController::class, 'storeManual']);
    Route::post('/transaksi/{id}/approve', [TransactionAdminController::class, 'approve']);
    Route::get('/request-penarikan', [RequestPenarikanController::class, 'index']);
    Route::post('/request-penarikan', [RequestPenarikanController::class, 'store']);
    Route::post('/request-penarikan/{id}/decision', [RequestPenarikanAdminController::class, 'decide']);
    Route::get('/jenis-penarikan', [JenisPenarikanController::class, 'index']);
    Route::post('/jenis-penarikan', [JenisPenarikanController::class, 'store']);
    Route::put('/jenis-penarikan/{id}', [JenisPenarikanController::class, 'update']);
    Route::patch('/jenis-penarikan/{id}/status', [JenisPenarikanController::class, 'toggleStatus']);
    Route::put('/transaksi/manual/{id}', [TransactionAdminController::class, 'updateManual']);
    Route::delete('/transaksi/manual/{id}', [TransactionAdminController::class, 'destroyManual']);
});
