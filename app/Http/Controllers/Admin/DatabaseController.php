<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DatabaseController extends Controller
{
    private const PAGE_SIZE = 50;

    private const EXCLUDED_TABLES = [
        'cache',
        'cache_locks',
        'failed_jobs',
        'job_batches',
        'jobs',
        'migrations',
        'password_reset_tokens',
        'personal_access_tokens',
        'sessions',
    ];

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);

        $tables = $this->availableTables();
        $table = $request->query('table') ?: ($tables[0] ?? null);
        abort_if($table !== null && ! in_array($table, $tables, true), 404);

        $columns = $table ? $this->visibleColumns($table) : [];
        $rows = $table && $columns
            ? $this->queryTable($request, $table, $columns)
            : null;

        return view('admin.database.index', compact('tables', 'table', 'columns', 'rows'));
    }

    public function data(Request $request): JsonResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);

        abort_unless(
            config('app.env') === 'local'
                && in_array($request->ip(), ['127.0.0.1', '::1'], true),
            403,
            'Endpoint pemeriksaan database hanya tersedia dari localhost saat APP_ENV=local.'
        );

        $validated = $request->validate([
            'table' => ['nullable', 'string', 'max:128'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $tables = $this->availableTables();
        $table = $validated['table'] ?? ($tables[0] ?? null);

        if ($table !== null && ! in_array($table, $tables, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Tabel tidak ditemukan atau tidak dapat ditampilkan.',
            ], 404);
        }

        $columns = $table ? $this->visibleColumns($table) : [];
        $rows = $table && $columns
            ? $this->queryTable($request, $table, $columns)
            : null;

        return response()->json([
            'success' => true,
            'message' => 'Data database berhasil diambil.',
            'data' => [
                'tables' => $tables,
                'table' => $table,
                'columns' => $columns,
                'rows' => $rows?->items() ?? [],
                'pagination' => $rows ? [
                    'current_page' => $rows->currentPage(),
                    'last_page' => $rows->lastPage(),
                    'per_page' => $rows->perPage(),
                    'total' => $rows->total(),
                ] : null,
            ],
        ]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403);
    }

    private function availableTables(): array
    {
        $schema = DB::connection()->getDriverName() === 'mysql'
            ? DB::connection()->getDatabaseName()
            : null;

        return array_values(array_filter(
            Schema::getTableListing($schema, false),
            fn (string $table): bool => ! in_array(strtolower($table), self::EXCLUDED_TABLES, true)
                && ! preg_match('/(?:token|password|secret|credential|session|cache)/i', $table)
        ));
    }

    private function visibleColumns(string $table): array
    {
        return array_values(array_filter(
            Schema::getColumnListing($table),
            fn (string $column): bool => ! preg_match(
                '/(?:password|remember.?token|token|secret|credential|authorization|(?:api|private|access|encryption)[_-]?key|(?:^|[_-])key(?:$|[_-]))/i',
                $column
            )
        ));
    }

    private function queryTable(Request $request, string $table, array $columns): LengthAwarePaginator
    {
        return DB::table($table)
            ->select($columns)
            ->paginate(self::PAGE_SIZE, ['*'], 'page', $request->integer('page', 1))
            ->withQueryString();
    }
}
