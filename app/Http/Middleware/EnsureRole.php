<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => 'Your account is currently '.$user->status.'.'], 403);
        }

        if (! empty($roles) && ! $user->hasRole($roles)) {
            return response()->json([
                'message' => 'Forbidden. Insufficient role privileges.',
                'required_roles' => $roles,
                'current_role' => $user->role,
            ], 403);
        }

        return $next($request);
    }
}
