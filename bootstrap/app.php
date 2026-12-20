<?php

use App\Http\Middleware\AcademyContext;
use App\Http\Middleware\Administrator;
use App\Http\Middleware\StageGate;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $m) {
        $m->web(append: [AcademyContext::class]);
        $m->alias(['administrator' => Administrator::class, 'stage' => StageGate::class]);
        $m->prependToPriorityList(AuthenticatesRequests::class, StageGate::class);
        $m->prependToPriorityList(StageGate::class, AcademyContext::class);
        $m->redirectGuestsTo(fn () => url('/login'));
        $m->validateCsrfTokens(except: ['paypal/webhook']);
    })->withExceptions(function (Exceptions $exceptions) {})->create();
