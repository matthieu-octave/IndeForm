<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PlanificateurController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Tâches planifiées appelées par une Vercel Schedule (voir PlanificateurController). 404 sans CRON_SECRET.
Route::post('_planificateur/compte/{tache}', PlanificateurController::class)
    ->where('tache', '[a-z-]+')->withoutMiddleware([ValidateCsrfToken::class])->name('planificateur');

Route::view('mentions-legales', 'legal.mentions')->name('legal.notice');
Route::view('confidentialite', 'legal.privacy')->name('legal.privacy');

// Déconnexion demandée par un module (connexion unique) : connecté ou non, puis retour au module.
Route::get('deconnexion', [AuthController::class, 'logoutFromModule'])->name('logout.module');

Route::middleware('guest')->group(function () {
    Route::get('mot-de-passe-oublie', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('mot-de-passe-oublie', [PasswordResetController::class, 'email'])->name('password.email')->middleware('throttle:6,1');
    Route::get('reinitialiser-mot-de-passe/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('reinitialiser-mot-de-passe', [PasswordResetController::class, 'update'])->name('password.update')->middleware('throttle:6,1');
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation', [InvitationController::class, 'store'])->name('invitation.store')->middleware('throttle:6,1');
    Route::get('connexion', [AuthController::class, 'showLogin'])->name('login');
    Route::post('connexion', [AuthController::class, 'login'])->middleware('throttle:6,1');
    Route::get('inscription', [AuthController::class, 'showRegister'])->name('register');
    Route::post('inscription', [AuthController::class, 'register'])->middleware('throttle:6,1');
});

Route::middleware('auth')->group(function () {
    Route::post('deconnexion', [AuthController::class, 'logout'])->name('logout');

    Route::get('verifier-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('verifier-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])->name('verification.verify')->middleware(['signed', 'throttle:6,1']);
    Route::post('verifier-email/renvoyer', [EmailVerificationController::class, 'send'])->name('verification.send')->middleware('throttle:6,1');

    Route::middleware('verified')->group(function () {
        Route::get('/', DashboardController::class)->name('home');
        Route::get('compte', [AccountController::class, 'show'])->name('account.show');
        Route::put('compte/profil', [AccountController::class, 'updateProfile'])->name('account.profile');
        Route::put('compte/espace', [AccountController::class, 'updateWorkspace'])->name('account.workspace');
        Route::put('compte/mot-de-passe', [AccountController::class, 'updatePassword'])->name('account.password')->middleware('throttle:6,1');

        // Messagerie de la bêta (retours, bugs, suggestions).
        Route::get('retours', [FeedbackController::class, 'index'])->name('feedback.index');
        Route::get('retours/nouveau', [FeedbackController::class, 'create'])->name('feedback.create');
        Route::post('retours', [FeedbackController::class, 'store'])->name('feedback.store')->middleware('throttle:10,1');
        Route::get('retours/{feedback}', [FeedbackController::class, 'show'])->name('feedback.show');
        Route::post('retours/{feedback}/messages', [FeedbackController::class, 'reply'])->name('feedback.reply')->middleware('throttle:20,1');
        Route::get('retours/{feedback}/capture', [FeedbackController::class, 'screenshot'])->name('feedback.screenshot');
    });
});
