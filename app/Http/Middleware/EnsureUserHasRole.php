<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Handle an incoming request.
     *
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return ApiResponse::error('Autentikasi diperlukan. Token tidak valid atau belum disertakan.', 401);
        }

        if (! $user->is_active) {
            return ApiResponse::error('Akun pengguna tidak aktif.', 403);
        }

        if ($roles !== [] && ! in_array($user->role, $roles, true)) {
            return ApiResponse::error(
                'Anda tidak memiliki hak akses untuk melakukan operasi ini.',
                403
            );
        }

        return $next($request);
    }
}
