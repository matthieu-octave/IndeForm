<?php

use App\Http\Controllers\AuthController;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->appendToGroup('web', EnsureAccountActive::class);
        // PlanetHoster / Cloudflare terminent le HTTPS en amont : on fait confiance au proxy pour le schéma.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Jeton CSRF expiré (419) : page restée ouverte au-delà de la durée de session, ou page servie
        // depuis un cache. Au lieu de la page « 419 Page Expired », on termine la déconnexion demandée,
        // ou l'on revient au formulaire avec un message clair (sans les mots de passe saisis).
        $exceptions->render(function (HttpException $e, Request $request) {
            // JSON et Livewire (console) gardent le 419 : leur client sait le traiter.
            if ($e->getStatusCode() !== 419 || $request->expectsJson() || $request->isJson() || $request->hasHeader('X-Livewire')) {
                return null;
            }
            if ($request->routeIs('logout')) {
                return app(AuthController::class)->logout($request);
            }

            // Session perdue et page précédente réservée aux connectés : directement la connexion,
            // sinon la redirection intermédiaire du middleware « auth » ferait perdre le message.
            $target = url()->previous(route('login'));
            if (! $request->user()) {
                try {
                    $route = app('router')->getRoutes()->match(Request::create($target));
                    if (in_array('auth', $route->gatherMiddleware(), true)) {
                        $target = route('login');
                    }
                } catch (Throwable) {
                    $target = route('login');
                }
            }

            return redirect()->to($target)
                ->withInput($request->except(['_token', 'password', 'password_confirmation', 'current_password']))
                ->with('status', 'La page était ouverte depuis trop longtemps et sa sécurité a expiré. Recommencez : cela devrait fonctionner.');
        });
    })->create();
