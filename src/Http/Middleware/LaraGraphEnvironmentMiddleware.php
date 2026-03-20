<?php

namespace LaraGraph\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LaraGraphEnvironmentMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = config('laragraph.allowed_environments', ['local']);

        if (! app()->environment($allowed)) {
            abort(404);
        }

        return $next($request);
    }
}
