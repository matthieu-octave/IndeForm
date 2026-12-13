<?php

use App\Http\Controllers\BusinessProfileController;
use App\Http\Controllers\CalendarConnectionController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IndeformAuthController;
use App\Http\Controllers\InterventionController;
use App\Http\Controllers\InterventionPublicationController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PlanificateurController;
use App\Http\Controllers\SessionController;
use App\Http\Middleware\EnsureIndeformSession;
use App\Http\Middleware\IndeformOnly;
use App\Http\Middleware\LocalAuthOnly;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Tâches planifiées appelées par une Vercel Schedule (voir PlanificateurController). 404 sans CRON_SECRET.
Route::post('_planificateur/pilot/{tache}', PlanificateurController::class)
    ->where('tache', '[a-z-]+')->withoutMiddleware([ValidateCsrfToken::class])->name('planificateur');

Route::view('/confidentialite', 'legal.privacy')->name('legal.privacy');
Route::view('/mentions-legales', 'legal.mentions')->name('legal.notice');

Route::middleware('guest')->group(function () {
    Route::get('/connexion', [SessionController::class, 'create'])->name('login');
    // Connexion par mot de passe propre à Form'Pilot (AUTH_MODE=local, retour arrière).
    Route::post('/connexion', [SessionController::class, 'store'])->name('login.store')->middleware(LocalAuthOnly::class);

    // Connexion unique par le Compte Indé'Form (AUTH_MODE=indeform) : comptes, invitations et mots de passe y sont gérés.
    Route::middleware(IndeformOnly::class)->group(function () {
        Route::get('/auth/indeform', [IndeformAuthController::class, 'redirect'])->name('indeform.redirect');
        Route::get('/auth/indeform/callback', [IndeformAuthController::class, 'callback'])->name('indeform.callback');
    });
});

Route::get('/module-non-active', [IndeformAuthController::class, 'unavailable'])->name('indeform.unavailable')->middleware(['auth', IndeformOnly::class]);
Route::post('/deconnexion', [SessionController::class, 'destroy'])->name('logout')->middleware('auth');

Route::middleware(['auth', 'auth.session', EnsureIndeformSession::class])->group(function () {
    Route::get('/entreprise', [BusinessProfileController::class, 'edit'])->name('business.edit');
    Route::put('/entreprise', [BusinessProfileController::class, 'update'])->name('business.update');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::resource('clients', ClientController::class)->except(['show', 'create']);
    Route::get('/agenda', [InterventionController::class, 'calendar'])->name('agenda.index');
    Route::resource('interventions', InterventionController::class)->except(['show', 'create']);
    Route::post('/interventions/{intervention}/publier', [InterventionPublicationController::class, 'publish'])->name('interventions.publish');
    Route::post('/interventions/{intervention}/retirer', [InterventionPublicationController::class, 'withdraw'])->name('interventions.withdraw');
    Route::post('/interventions/validate-pending', [InterventionController::class, 'validatePending'])->name('interventions.validate-pending');
    Route::resource('invoices', InvoiceController::class)->only(['index', 'show', 'store', 'destroy']);
    Route::get('/invoices/{invoice}/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::post('/invoices/{invoice}/emettre', [InvoiceController::class, 'markIssued'])->name('invoices.issue');
    Route::post('/invoices/{invoice}/paiement', [InvoiceController::class, 'markPaid'])->name('invoices.pay');

    Route::get('/connexions', [CalendarConnectionController::class, 'index'])->name('connections');
    Route::post('/connexions/conflits/{conflict}', [CalendarConnectionController::class, 'resolve'])->name('connections.conflicts.resolve');
    foreach (['google', 'outlook'] as $provider) {
        Route::prefix('connexions/'.$provider)->name('connections.'.$provider.'.')->group(function () use ($provider) {
            Route::get('/', [CalendarConnectionController::class, 'authorizeProvider'])->defaults('provider', $provider)->name('redirect');
            Route::get('/callback', [CalendarConnectionController::class, 'callback'])->defaults('provider', $provider)->name('callback');
            Route::post('/synchroniser', [CalendarConnectionController::class, 'sync'])->defaults('provider', $provider)->name('sync');
            Route::put('/reglages', [CalendarConnectionController::class, 'settings'])->defaults('provider', $provider)->name('settings');
            Route::delete('/', [CalendarConnectionController::class, 'disconnect'])->defaults('provider', $provider)->name('disconnect');
        });
    }
});
