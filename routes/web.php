<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Admin\DatabaseController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/admin/database', [DatabaseController::class, 'index'])
        ->name('admin.database.index');
    Route::get('/admin/database/data', [DatabaseController::class, 'data'])
        ->name('admin.database.data');
    Route::get('/admin/users', [DatabaseController::class, 'index'])
        ->name('admin.users.index');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
