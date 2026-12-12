<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class SerializePlanWrites
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Take the same account lock as ReadingLogService before checking
        // active status, existing logs or completion on either client.
        return DB::transaction(function () use ($request, $next): Response {
            User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $request->user()->refresh();

            return $next($request);
        });
    }
}
