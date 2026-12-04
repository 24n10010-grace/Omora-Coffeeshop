<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

class ApiResponse
{
    public const VERSION = 'v1.0';

    /**
     * Build standard API success response.
     */
    public static function success(
        mixed $data = null,
        string $message = 'Operasi berhasil dilakukan.',
        int $status = 200,
        array $extraMeta = []
    ): JsonResponse {
        $meta = array_merge([
            'version'   => self::VERSION,
            'timestamp' => now()->toIso8601String(),
        ], $extraMeta);

        $payload = [
            'success' => true,
            'message' => $message,
            'data'    => $data,
            'meta'    => $meta,
        ];

        return response()->json($payload, $status);
    }

    /**
     * Build paginated API success response preserving data array and meta.pagination.
     */
    public static function paginated(
        LengthAwarePaginator $paginator,
        string $resourceClass,
        string $message = 'Data berhasil dimuat.'
    ): JsonResponse {
        /** @var class-string<JsonResource> $resourceClass */
        $items = $resourceClass::collection($paginator->items())->resolve();

        return self::success(
            data: $items,
            message: $message,
            status: 200,
            extraMeta: [
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page'     => $paginator->perPage(),
                    'total'        => $paginator->total(),
                    'total_pages'  => $paginator->lastPage(),
                ],
            ]
        );
    }

    /**
     * Build standard API error response.
     */
    public static function error(
        string $message = 'Terjadi kesalahan.',
        int $status = 400,
        ?array $errors = null
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== null) {
            $payload['errors'] = $errors;
        }

        $payload['meta'] = [
            'version'   => self::VERSION,
            'timestamp' => now()->toIso8601String(),
        ];

        return response()->json($payload, $status);
    }
}
