<?php

namespace App\Http\Middleware;

use App\Services\AccountAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Cuts off access straight away when an account or its employee becomes inactive, or a password reset is required. */
class EnsureAccountActive
{
    public function __construct(private readonly AccountAccessService $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (! $user->canSignIn() || $user->mustResetPassword())) {
            $this->access->revokeAll($user);

            if ($request->hasSession()) {
                $request->session()->invalidate();
            }

            return response()->json([
                'message' => $user->canSignIn() ? 'Reset your password to continue.' : 'This account is inactive.',
            ], 401);
        }

        return $next($request);
    }
}
