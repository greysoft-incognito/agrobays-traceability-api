<?php

namespace App\Http\Middleware;

use App\Support\RuntimeLimits;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops any database query an API request runs once it passes the configured timeout, and
 * puts the session back to the server default afterwards.
 */
class LimitQueryTime
{
    public function handle(Request $request, Closure $next): Response
    {
        $seconds = RuntimeLimits::queryTimeout();

        DB::select('select set_config(?, ?, false)', ['statement_timeout', $seconds ? "{$seconds}s" : '0']);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        DB::statement('reset statement_timeout');
    }
}
