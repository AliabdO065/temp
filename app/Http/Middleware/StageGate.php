<?php

namespace App\Http\Middleware;

use App\Services\Site;
use Closure;

class StageGate
{
    public function handle($request, Closure $next, int $stage = 1)
    {
        abort_unless(app(Site::class)->stage() >= $stage, 404);

        return $next($request);
    }
}
