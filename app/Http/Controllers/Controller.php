<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

abstract class Controller
{
    protected function authorizeAdminOnly(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403);
    }

    protected function apiPaginationOptions(Request $request): array
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'perPage' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return [
            $validated['per_page'] ?? $validated['perPage'] ?? 15,
            $validated['page'] ?? 1,
        ];
    }

    protected function paginatedResponse(LengthAwarePaginator $results, string $message): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $results->items(),
            'pagination' => [
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
                'per_page' => $results->perPage(),
                'total' => $results->total(),
            ],
        ]);
    }

    protected function authorizeAdminOrWali(Request $request): bool
    {
        $role = $request->user()->role;

        abort_unless(in_array($role, ['admin', 'wali'], true), 403);

        return $role === 'admin';
    }
}
