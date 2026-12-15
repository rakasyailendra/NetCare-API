<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Unauthenticated. Silakan login terlebih dahulu.',
            ], 401);
        }

        if (! in_array($user->role, $roles, true)) {
            try {
                AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'unauthorized_access_attempt',
                    'auditable_type' => 'Route',
                    'auditable_id' => $user->id,
                    'old_values' => ['role' => $user->role],
                    'new_values' => ['required_roles' => $roles, 'path' => $request->path()],
                    'reason' => 'Percobaan akses 403 ke ' . $request->method() . ' /' . $request->path(),
                ]);
            } catch (\Throwable) {
                // never block 403 response if audit logging fails
            }

            return response()->json([
                'message' => 'Forbidden. Role Anda (' . $user->role . ') tidak memiliki akses ke resource ini.',
                'code' => 403,
            ], 403);
        }

        return $next($request);
    }
}
