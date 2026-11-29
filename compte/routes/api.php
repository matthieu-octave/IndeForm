<?php

use App\Http\Controllers\Api\MeController;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Middleware\CheckToken;

/*
 * API v1 du Compte Indé'Form (préfixe /api/v1), lue par les modules avec un jeton OAuth.
 * Limite : 120 requêtes par minute et par jeton (spec § 5.5).
 */
Route::middleware(['auth:api', 'throttle:120,1'])->group(function () {
    Route::get('me', MeController::class)->middleware(CheckToken::using('profile'))->name('api.me');
});
