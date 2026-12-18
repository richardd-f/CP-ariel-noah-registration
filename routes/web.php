<?php

use App\Http\Controllers\Auth\SupabaseAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\RegistrationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [RegistrationController::class, 'index'])->name('home');
Route::post('/register', [RegistrationController::class, 'store'])->name('register.store');
Route::get('/registration/{ticketId}/confirm', [RegistrationController::class, 'confirm'])
    ->middleware('signed')
    ->name('registration.confirm');
Route::get('/ticket/{ticketId}', [RegistrationController::class, 'show'])->name('ticket.show');
Route::get('/ticket/{ticketId}/download', [RegistrationController::class, 'download'])->name('ticket.download');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SupabaseAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [SupabaseAuthController::class, 'login'])->name('login.store');
    Route::get('/signup', [SupabaseAuthController::class, 'showRegister'])->name('signup');
    Route::post('/signup', [SupabaseAuthController::class, 'register'])->name('signup.store');
    Route::get('/auth/google', [SupabaseAuthController::class, 'redirectToGoogle'])->name('auth.google');
});

Route::get('/auth/callback', [SupabaseAuthController::class, 'handleOAuthCallback'])->name('auth.callback');

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [SupabaseAuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/auth/realtime-token', [SupabaseAuthController::class, 'realtimeToken'])->name('auth.realtime-token');
});
