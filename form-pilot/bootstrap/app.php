<?php

use App\Http\Controllers\SessionController;
use App\Http\Middleware\ServerTiming;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(prepend: [ServerTiming::class]);
        // Derrière un proxy qui termine le HTTPS (Vercel) : TRUSTED_PROXIES=* dans l'image. Vide sur PlanetHoster.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Jeton CSRF expiré (419) : page restée ouverte au-delà de la durée de session, ou page servie
        // depuis un cache. Au lieu de la page « 419 Page Expired », on termine la déconnexion demandée,
        // ou l'on revient au formulaire avec un message clair (sans les mots de passe saisis).
        $exceptions->render(function (HttpException $e, Request $request) {
            // JSON et Livewire (console) gardent le 419 : leur client sait le traiter.
            if ($e->getStatusCode() !== 419 || $request->expectsJson() || $request->isJson() || $request->hasHeader('X-Livewire')) {
                return null;
            }
            if ($request->routeIs('logout')) {
                return app(SessionController::class)->destroy($request);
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
                ->with('error', 'La page était ouverte depuis trop longtemps et sa sécurité a expiré. Recommencez : cela devrait fonctionner.');
        });
    })->create();
