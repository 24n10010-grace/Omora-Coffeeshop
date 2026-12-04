<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M01: Authenticate user and issue Sanctum bearer token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $login = $credentials['username'];

        $user = User::with('outlet')
            ->where('username', $login)
            ->orWhere('email', $login)
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return ApiResponse::error('Username atau password tidak valid.', 401);
        }

        if (! $user->is_active) {
            return ApiResponse::error('Akun pengguna tidak aktif. Hubungi Owner.', 403);
        }

        $tokenName = $credentials['device_name'] ?? 'api-token';
        $token = $user->createToken($tokenName)->plainTextToken;

        $this->activityLog->record(
            $user,
            'LOGIN',
            'M01',
            "Pengguna {$user->username} ({$user->role}) berhasil login.",
            $request
        );

        return ApiResponse::success([
            'token'      => $token,
            'token_type' => 'Bearer',
            'user'       => (new UserResource($user))->resolve(),
        ], 'Login berhasil.');
    }

    /**
     * M01: Revoke active Sanctum bearer token.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user?->currentAccessToken()?->delete();

        if ($user) {
            $this->activityLog->record(
                $user,
                'LOGOUT',
                'M01',
                "Pengguna {$user->username} mengakhiri sesi.",
                $request
            );
        }

        return ApiResponse::success(null, 'Sesi login berhasil diakhiri.');
    }

    /**
     * M01: Return authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('outlet');

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'Profil pengguna berhasil dimuat.'
        );
    }
}
