<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** permission:a,b needs both. permission:a|b needs either. */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$required): Response
    {
        $held = $request->user()?->permissionKeys() ?? [];

        foreach ($required as $group) {
            if (array_intersect(explode('|', $group), $held) === []) {
                return response()->json(['message' => 'You do not have permission to do this.'], 403);
            }
        }

        return $next($request);
    }
}
