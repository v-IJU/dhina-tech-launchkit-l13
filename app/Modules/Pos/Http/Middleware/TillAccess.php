<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Middleware;

use App\Modules\Stores\Models\Register;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth:sanctum on /api/pos/v1: only till (register) tokens, only active tills of active stores.
 * A disabled till gets 401 with "wipe": true, and the till deletes its local data.
 */
class TillAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $register = $request->user();
        if (! $register instanceof Register) {
            return response()->json(['message' => 'This token cannot use the till API.'], 403);
        }
        if (! $register->isActive() || ! $register->store || ! $register->store->is_active) {
            return response()->json(['message' => 'This till has been disabled.', 'wipe' => true], 401);
        }
        if (! $register->last_seen_at || $register->last_seen_at->lt(now()->subMinute())) {
            $register->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
