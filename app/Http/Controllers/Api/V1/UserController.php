<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\User\StoreUserRequest;
use App\Http\Requests\Api\V1\User\UpdateUserRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog
    ) {}

    /**
     * M01: List users (Owner only).
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::with('outlet')->orderBy('id');

        if ($request->filled('role')) {
            $query->where('role', $request->string('role')->toString());
        }

        if ($request->filled('outlet_id')) {
            $query->where('outlet_id', $request->integer('outlet_id'));
        }

        if ($request->has('is_active') && $request->input('is_active') !== '') {
            $query->where('is_active', filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('nama_lengkap', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::paginated($paginator, UserResource::class, 'Daftar pengguna berhasil dimuat.');
    }

    /**
     * M01: Create new user (Owner only).
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_active'] = $data['is_active'] ?? true;

        $user = User::create($data);
        $user->load('outlet');

        $this->activityLog->record(
            $request->user(),
            'CREATE',
            'M01',
            "Menambahkan akun pengguna {$user->username} dengan role {$user->role}.",
            $request
        );

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'Pengguna baru berhasil ditambahkan.',
            201
        );
    }

    /**
     * M01: Show user detail (Owner only).
     */
    public function show(User $user): JsonResponse
    {
        $user->load('outlet');

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'Detail pengguna berhasil dimuat.'
        );
    }

    /**
     * M01: Update user account (Owner only).
     */
    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();

        if ($user->id === $request->user()->id && array_key_exists('is_active', $data) && ! $data['is_active']) {
            return ApiResponse::error('Tidak dapat menonaktifkan akun sendiri yang sedang login.', 422, [
                'is_active' => ['Akun yang sedang aktif digunakan tidak dapat dinonaktifkan.'],
            ]);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);
        $user->load('outlet');

        if (array_key_exists('is_active', $data) && ! $data['is_active']) {
            $user->tokens()->delete();
        }

        $this->activityLog->record(
            $request->user(),
            'UPDATE',
            'M01',
            "Memperbarui akun pengguna {$user->username}.",
            $request
        );

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'Data pengguna berhasil diperbarui.'
        );
    }

    /**
     * M01: Soft-disable user account (Owner only).
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return ApiResponse::error('Tidak dapat menonaktifkan akun sendiri yang sedang login.', 422, [
                'id' => ['Akun yang sedang aktif digunakan tidak dapat dinonaktifkan.'],
            ]);
        }

        $user->update(['is_active' => false]);
        $user->tokens()->delete();
        $user->load('outlet');

        $this->activityLog->record(
            $request->user(),
            'DEACTIVATE',
            'M01',
            "Menonaktifkan akun pengguna {$user->username}.",
            $request
        );

        return ApiResponse::success(
            (new UserResource($user))->resolve(),
            'Akun pengguna berhasil dinonaktifkan.'
        );
    }
}
