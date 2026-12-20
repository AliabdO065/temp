<?php

namespace App\Http\Middleware;

use Closure;

class Administrator
{
    public function handle($request, Closure $next)
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        return $next($request);
    }
}
